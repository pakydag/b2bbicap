<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyncGiacenze extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'b2b:sync-giacenze {--force : Forza la sincronizzazione ignorando il cooldown}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Scarica l\'ultimo file Giacenza.csv dal server FTPS (51.75.145.169 / Output/Giacenza.csv)';

    /**
     * Cooldown in secondi tra sincronizzazioni (30s)
     */
    protected int $cooldownSeconds = 30;

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $lockKey = 'b2b_sync_giacenze_process_lock';
        $lock = Cache::lock($lockKey, 60);

        if (!$lock->get()) {
            $msg = "[SyncGiacenze] Un'altra sincronizzazione giacenze è già in corso. Operazione saltata.";
            $this->warn($msg);
            Log::info($msg);
            return 0;
        }

        try {
            // Controllo Cooldown (1 minuto)
            if (!$this->option('force')) {
                $lastSync = Cache::get('b2b_last_giacenze_sync_timestamp');
                if ($lastSync) {
                    $secondsAgo = (int) abs(now()->diffInSeconds($lastSync));
                    if ($secondsAgo < $this->cooldownSeconds) {
                        $remaining = $this->cooldownSeconds - $secondsAgo;
                        $this->info("[SyncGiacenze] Le giacenze sono già state aggiornate {$secondsAgo} secondi fa. Prossimo aggiornamento tra {$remaining}s.");
                        return 0;
                    }
                }
            }

            $host = env('FTPS_GIACENZE_HOST', '51.75.145.169');
            $username = env('FTPS_GIACENZE_USERNAME', 'bicapb2b');
            $password = env('FTPS_GIACENZE_PASSWORD', 'lB24RiL=^D');
            $remotePath = env('FTPS_GIACENZE_REMOTE_PATH', 'Output/Giacenza.csv');
            $destination = base_path('Giacenza.csv');
            $tempPath = sys_get_temp_dir() . '/Giacenza_temp_' . uniqid() . '.csv';

            $this->info("Connessione al server FTPS ({$host})...");

            // Prova prima con FTPS (ftp_ssl_connect) poi fallback a ftp_connect
            $conn = @ftp_ssl_connect($host, 21, 15);
            if (!$conn) {
                $this->warn("Impossibile connettersi via SSL, provo FTP standard...");
                $conn = @ftp_connect($host, 21, 15);
            }

            if (!$conn) {
                $msg = "Impossibile connettersi al server FTP/FTPS {$host}";
                $this->error($msg);
                Log::error("[SyncGiacenze] {$msg}");
                return 1;
            }

            $login = @ftp_login($conn, $username, $password);
            if (!$login) {
                $msg = "Autenticazione FTP fallita per l'utente {$username}";
                $this->error($msg);
                Log::error("[SyncGiacenze] {$msg}");
                ftp_close($conn);
                return 1;
            }

            ftp_pasv($conn, true);

            $this->info("Scaricamento del file {$remotePath}...");
            $downloadOk = @ftp_get($conn, $tempPath, $remotePath, FTP_BINARY);

            ftp_close($conn);

            if (!$downloadOk || !file_exists($tempPath) || filesize($tempPath) === 0) {
                $msg = "Download del file {$remotePath} fallito oppure file vuoto.";
                $this->error($msg);
                Log::error("[SyncGiacenze] {$msg}");
                if (file_exists($tempPath)) {
                    @unlink($tempPath);
                }
                return 1;
            }

            // Sostituzione sicura del file Giacenza.csv
            @copy($tempPath, $destination);
            @unlink($tempPath);
            @chmod($destination, 0666);

            $size = filesize($destination);
            $this->info("File Giacenza.csv aggiornato con successo! Dimensione: {$size} byte.");
            Log::info("[SyncGiacenze] Giacenza.csv sincronizzato con successo. Dimensione: {$size} byte.");

            // Aggiorna le disponibilità delle varianti nel database
            $this->updateProductStocks();

            Cache::put('b2b_last_giacenze_sync_timestamp', now(), 86400);

            return 0;
        } catch (\Throwable $e) {
            $err = "[SyncGiacenze] Errore durante sincronizzazione giacenze: " . $e->getMessage();
            $this->error($err);
            Log::error($err, ['exception' => $e]);
            return 1;
        } finally {
            optional($lock)->release();
        }
    }

    protected function updateProductStocks()
    {
        $this->info("Aggiornamento prezzi B2B e disponibilità varianti da Giacenza.csv...");
        
        $agentController = app(\App\Http\Controllers\Agent\AgentPortalController::class);
        $giacenzaData = $agentController->getGiacenzaData();
        $products = \App\Models\B2bProduct::with('variants')->get();
        $updatedVariantsCount = 0;
        $updatedPricesCount = 0;

        foreach ($products as $product) {
            $match = $agentController->findGiacenzaMatch($product, $giacenzaData);
            if ($match) {
                $dirty = false;

                // Aggiorna prezzo B2B dalla colonna F del file Giacenza.csv
                if (!empty($match['price']) && (float)$match['price'] > 0) {
                    $newPrice = (float)$match['price'];
                    if (abs((float)$product->price - $newPrice) > 0.001) {
                        $product->price = $newPrice;
                        $dirty = true;
                        $updatedPricesCount++;
                    }
                }

                if (isset($match['current_stock'])) {
                    $totalStock = 0;
                    foreach ($product->variants as $variant) {
                        $size = $variant->size;
                        $qty = max(0, (int)($match['current_stock'][$size] ?? 0));
                        if ((int)$variant->quantity !== $qty) {
                            $variant->quantity = $qty;
                            $variant->save();
                            $updatedVariantsCount++;
                        }
                        $totalStock += $qty;
                    }
                    $hasStock = ($totalStock > 0);
                    if ($product->has_stock !== $hasStock) {
                        $product->has_stock = $hasStock;
                        $dirty = true;
                    }
                }

                if ($dirty) {
                    $product->save();
                }
            }
        }
        
        $this->info("Aggiornati prezzi B2B per $updatedPricesCount prodotti e disponibilità per $updatedVariantsCount varianti.");
        Log::info("[SyncGiacenze] Aggiornati prezzi B2B per $updatedPricesCount prodotti e disponibilità per $updatedVariantsCount varianti.");
    }
}
