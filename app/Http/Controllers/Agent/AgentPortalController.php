<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\B2bProduct;
use App\Models\B2bProductVariant;
use App\Models\B2bOrder;
use App\Models\B2bOrderItem;
use App\Models\B2bCustomer;
use App\Models\B2bBrand;
use App\Models\B2bPriceList;
use App\Models\B2bPriceListItem;
use App\Models\B2bCart;
use App\Models\Contact;
use App\Models\User;

class AgentPortalController extends Controller
{
    public function dashboard()
    {
        $user = auth()->user();

        if ($user->role === 'customer') {
            $query = B2bOrder::where('b2b_customer_id', $user->b2b_customer_id);
        } else {
            $customerIds = $user->b2bCustomers()->pluck('b2b_customers.id');
            $query = B2bOrder::where(function($q) use ($user, $customerIds) {
                $q->where('agent_id', $user->id)
                  ->orWhereIn('b2b_customer_id', $customerIds);
            });
        }

        $stats = [
            'orders_count' => (clone $query)->count(),
            'pending_orders' => (clone $query)->where('status', 'pending')->count(),
            'total_volume' => (clone $query)->where('status', 'confirmed')->sum('total_amount'),
        ];
        
        $recent_orders = (clone $query)->with('customer')->latest()->take(5)->get();
        
        return view('agent.dashboard', compact('stats', 'recent_orders'));
    }

    public function catalog(Request $request)
    {
        $user = auth()->user();
        if ($user->role === 'customer') {
            $brandIds = \App\Models\B2bBrand::pluck('id');
            $authorizedBrands = \App\Models\B2bBrand::all();
            $allAgentProducts = B2bProduct::where('is_active', true)->get();
        } else {
            $user->load('b2bBrands');
            $brandIds = $user->b2bBrands->pluck('id');
            $authorizedBrands = $user->b2bBrands;
            $allAgentProducts = B2bProduct::whereIn('b2b_brand_id', $brandIds)->where('is_active', true)->get();
        }
        
        $isEn = app()->getLocale() === 'en';
        $filterOptions = [
            'settori' => [],
            'tipologie' => [],
            'categorie' => [],
            'materiali' => [],
            'puntali' => [],
            'suole' => [],
            'calzate' => [],
            'norme' => [],
        ];
        
        $settoreKey = $isEn ? 'SETTORE-DI-UTILIZZO-EN' : 'SETTORE-DI-UTILIZZO-IT';
        $tipologiaKey = $isEn ? 'TIPOLOGIA-FILTRO-EN' : 'TIPOLOGIA-FILTRO-IT';
        $materialeKey = $isEn ? 'MATERIALE-FILTRO-EN' : 'MATERIALE-FILTRO-IT';
        $puntaleKey = $isEn ? 'PUNTALE-FILTRO-EN' : 'PUNTALE-FILTRO-IT';
        $suolaKey = $isEn ? 'SUOLA-FILTRO-EN' : 'SUOLA-FILTRO-IT';

        foreach ($allAgentProducts as $p) {
            $c = $p->characteristics ?? [];
            $settoreVal = !empty($c[$settoreKey]) ? $c[$settoreKey] : ($c['SETTORE-DI-UTILIZZO-IT'] ?? '');
            if (!empty($settoreVal)) {
                $parts = array_map('trim', explode('/', $settoreVal));
                foreach ($parts as $part) {
                    if ($part !== '') $filterOptions['settori'][$part] = true;
                }
            }
            $tipVal = !empty($c[$tipologiaKey]) ? $c[$tipologiaKey] : ($c['TIPOLOGIA-FILTRO-IT'] ?? '');
            if (!empty($tipVal)) $filterOptions['tipologie'][trim($tipVal)] = true;

            if (!empty($c['CAT-SICUREZZA-FILTRO'])) $filterOptions['categorie'][trim($c['CAT-SICUREZZA-FILTRO'])] = true;

            $matVal = !empty($c[$materialeKey]) ? $c[$materialeKey] : ($c['MATERIALE-FILTRO-IT'] ?? '');
            if (!empty($matVal)) $filterOptions['materiali'][trim($matVal)] = true;

            $puntVal = !empty($c[$puntaleKey]) ? $c[$puntaleKey] : ($c['PUNTALE-FILTRO-IT'] ?? '');
            if (!empty($puntVal)) $filterOptions['puntali'][trim($puntVal)] = true;

            $suolaVal = !empty($c[$suolaKey]) ? $c[$suolaKey] : ($c['SUOLA-FILTRO-IT'] ?? '');
            if (!empty($suolaVal)) $filterOptions['suole'][trim($suolaVal)] = true;

            if (!empty($c['CALZATA'])) $filterOptions['calzate'][trim($c['CALZATA'])] = true;
            if (!empty($c['NORMA'])) $filterOptions['norme'][trim($c['NORMA'])] = true;
        }
        
        foreach ($filterOptions as $key => &$values) {
            $values = array_keys($values);
            sort($values);
        }
        
        // 2. Applica i filtri alla query
        $query = B2bProduct::whereIn('b2b_brand_id', $brandIds)->where('is_active', true);
        
        if ($request->filled('brands')) {
            $query->whereIn('b2b_brand_id', $request->brands);
        }
        
        if ($request->filled('search')) {
            $query->where(function($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                  ->orWhere('code', 'like', '%' . $request->search . '%');
            });
        }
        
        if ($request->filled('settori')) {
            $query->where(function($q) use ($request) {
                foreach ($request->settori as $sector) {
                    $q->orWhere('characteristics->SETTORE-DI-UTILIZZO-IT', 'like', '%' . $sector . '%')
                      ->orWhere('characteristics->SETTORE-DI-UTILIZZO-EN', 'like', '%' . $sector . '%');
                }
            });
        }
        
        if ($request->filled('tipologie')) {
            $query->where(function($q) use ($request) {
                $q->whereIn('characteristics->TIPOLOGIA-FILTRO-IT', $request->tipologie)
                  ->orWhereIn('characteristics->TIPOLOGIA-FILTRO-EN', $request->tipologie);
            });
        }
        
        if ($request->filled('categorie')) {
            $query->whereIn('characteristics->CAT-SICUREZZA-FILTRO', $request->categorie);
        }
        
        if ($request->filled('materiali')) {
            $query->where(function($q) use ($request) {
                $q->whereIn('characteristics->MATERIALE-FILTRO-IT', $request->materiali)
                  ->orWhereIn('characteristics->MATERIALE-FILTRO-EN', $request->materiali);
            });
        }
        
        if ($request->filled('puntali')) {
            $query->where(function($q) use ($request) {
                $q->whereIn('characteristics->PUNTALE-FILTRO-IT', $request->puntali)
                  ->orWhereIn('characteristics->PUNTALE-FILTRO-EN', $request->puntali);
            });
        }
        
        if ($request->filled('suole')) {
            $query->where(function($q) use ($request) {
                $q->whereIn('characteristics->SUOLA-FILTRO-IT', $request->suole)
                  ->orWhereIn('characteristics->SUOLA-FILTRO-EN', $request->suole);
            });
        }
        
        if ($request->filled('calzate')) {
            $query->whereIn('characteristics->CALZATA', $request->calzate);
        }
        
        if ($request->filled('norme')) {
            $query->whereIn('characteristics->NORMA', $request->norme);
        }
        
        $products = $query->with('brand', 'variants')->get();
        
        $customer = $this->getSelectedCustomer($request);
        $giacenzaData = $this->getGiacenzaData();
        $products->each(function($p) use ($giacenzaData, $customer) {
            $match = $this->findGiacenzaMatch($p, $giacenzaData);
            if ($match) {
                $p->is_synchronized = true;
                $p->giacenza_total = $match['total_qty'];
            } else {
                $p->is_synchronized = false;
                $p->giacenza_total = 0;
            }

            $p->price_details = $p->getPriceDetailsForCustomer($customer, 1);
            $p->calculated_price = $p->price_details['unit_price'];
        });
        
        return view('agent.catalog', compact('products', 'authorizedBrands', 'filterOptions', 'customer'));
    }

    public function selectCustomer(Request $request)
    {
        $user = auth()->user();
        if ($user->role === 'customer') {
            abort(403, 'Azione non consentita per i clienti.');
        }

        $customerId = $request->input('b2b_customer_id');

        if (!empty($customerId)) {
            $customerIds = $user->b2bCustomers()->pluck('b2b_customers.id');
            if ($user->role === 'agent' && !$customerIds->contains($customerId)) {
                abort(403, 'Cliente non assegnato a questo agente.');
            }
            session()->put('b2b_selected_customer_id', $customerId);
            $customer = B2bCustomer::with('priceList')->find($customerId);
            if ($customer && !empty($customer->locale)) {
                session(['locale' => $customer->locale]);
                \Illuminate\Support\Facades\App::setLocale($customer->locale);
            }
        } else {
            session()->forget('b2b_selected_customer_id');
            $customer = null;
        }

        // Ricalcola i prezzi per l'intero carrello con il listino del cliente
        $cart = session()->get('b2b_cart', []);
        if (!empty($cart)) {
            $cart = $this->recalculateCartPrices($cart, $customer);
            session()->put('b2b_cart', $cart);
            $this->persistCart($cart);
        }

        $isEn = $this->isEnglishLocale($customer);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'customer_id' => $customerId,
                'customer_name' => $customer ? $customer->business_name : null,
                'price_list_name' => $customer && $customer->b2b_price_list_id ? optional($customer->priceList)->name : null,
                'cart_count' => count($cart),
            ]);
        }

        $msg = $customer 
            ? ($isEn 
                ? "Active customer set: {$customer->business_name}. Catalog and cart prices updated to their price list."
                : "Cliente attivo impostato: {$customer->business_name}. I prezzi del catalogo e del carrello sono stati aggiornati al suo listino.")
            : ($isEn 
                ? "Customer selection removed. Base list prices are now shown."
                : "Selezione cliente rimossa. Vengono mostrati i prezzi di listino base.");

        return redirect()->back()->with('success', $msg);
    }

    protected function isEnglishLocale(?B2bCustomer $customer = null): bool
    {
        if (app()->getLocale() === 'en' || session('locale') === 'en') {
            return true;
        }
        if ($customer && $customer->locale === 'en') {
            return true;
        }
        $selectedCust = $this->getSelectedCustomer();
        if ($selectedCust && $selectedCust->locale === 'en') {
            return true;
        }
        return false;
    }

    protected function getSelectedCustomer(?Request $request = null)
    {
        $user = auth()->user();
        if (!$user) return null;

        if ($user->role === 'customer') {
            return $user->b2bCustomer ? $user->b2bCustomer->loadMissing('priceList') : null;
        }

        if ($user->role === 'agent' || $user->role === 'admin') {
            $customerId = ($request ? $request->input('b2b_customer_id') : null)
                ?? session('b2b_selected_customer_id');

            if ($customerId) {
                session()->put('b2b_selected_customer_id', $customerId);
                return B2bCustomer::with('priceList')->find($customerId);
            }
        }

        return null;
    }

    public function product(B2bProduct $product)
    {
        $user = auth()->user();
        if ($user->role === 'agent') {
            if (!$user->b2bBrands->contains($product->b2b_brand_id)) {
                abort(403);
            }
        }
        
        $product->load('brand', 'variants');
        
        $customer = $this->getSelectedCustomer();
        $priceDetails = $product->getPriceDetailsForCustomer($customer, 1);

        $giacenzaData = $this->getGiacenzaData();
        $giacenzaMatch = $this->findGiacenzaMatch($product, $giacenzaData);
        
        $activeCustomer = $customer ?? ($user->role === 'customer' ? $user->b2bCustomer : null);
        $assignedPriceList = null;
        $specificTiers = collect();
        $generalTiers = collect();

        if ($activeCustomer && $activeCustomer->b2b_price_list_id) {
            $assignedPriceList = \App\Models\B2bPriceList::find($activeCustomer->b2b_price_list_id);
            if ($assignedPriceList) {
                $specificTiers = \App\Models\B2bPriceListItem::where('b2b_price_list_id', $assignedPriceList->id)
                    ->where('b2b_product_id', $product->id)
                    ->orderBy('min_quantity', 'asc')
                    ->get();
                $generalTiers = \App\Models\B2bPriceListItem::where('b2b_price_list_id', $assignedPriceList->id)
                    ->whereNull('b2b_product_id')
                    ->orderBy('min_quantity', 'asc')
                    ->get();
            }
        }

        return view('agent.product', compact('product', 'giacenzaMatch', 'priceDetails', 'customer', 'assignedPriceList', 'specificTiers', 'generalTiers'));
    }

    public function productVariant(B2bProduct $product)
    {
        return redirect()->route('agent.product', $product->id);
    }

    private function recalculateCartPrices(array $cart, $customer)
    {
        // Essendo un ordine unico, la quantità totale dell'intero carrello determina lo sconto/listino per tutti gli articoli
        $totalQuantity = 0;
        foreach ($cart as $item) {
            $totalQuantity += (int)($item['quantity'] ?? 0);
        }

        foreach ($cart as $index => $item) {
            if (!empty($item['product_id'])) {
                $product = B2bProduct::find($item['product_id']);
                if ($product) {
                    // Prezzo scontato in base alla quantità totale dell'ordine (a prescindere dalle date di consegna)
                    $details = $product->getPriceDetailsForCustomer($customer, $totalQuantity);
                    $cart[$index]['price'] = $details['unit_price'];
                    $cart[$index]['original_price'] = $details['original_price'];
                    $cart[$index]['price_details'] = [
                        'discount_type' => $details['discount_type'],
                        'discount_value' => $details['discount_value'],
                        'discount_2' => $details['discount_2'],
                        'discount_3' => $details['discount_3'],
                        'is_product_exception' => $details['is_product_exception'] ?? false,
                        'price_list_name' => $details['price_list_name'] ?? null,
                        'rule_summary' => $details['rule_summary'] ?? null,
                    ];
                }
            }
        }
        return $cart;
    }

    public function cart()
    {
        $customer = $this->getSelectedCustomer();
        $cart = session()->get('b2b_cart', []);
        
        $newCart = $this->recalculateCartPrices($cart, $customer);
        
        $updated = false;
        foreach ($cart as $index => $item) {
            if (($item['price'] ?? 0) != ($newCart[$index]['price'] ?? 0) || !isset($item['price_details'])) {
                $updated = true;
                break;
            }
        }
        $cart = $newCart;

        if ($updated) {
            session()->put('b2b_cart', $cart);
            $this->persistCart($cart);
        }

        $giacenzaData = $this->getGiacenzaData();
        foreach ($cart as $index => &$item) {
            $item['available_qty'] = 0;
            if (!empty($item['product_id'])) {
                $product = B2bProduct::find($item['product_id']);
                if ($product) {
                    $match = $this->findGiacenzaMatch($product, $giacenzaData);
                    if ($match) {
                        $size = $item['size'] ?? '';
                        $deliveryDate = $item['delivery_date'] ?? null;
                        $item['available_qty'] = $this->getAvailableStock($match, $size, $deliveryDate);
                    }
                }
            }
        }
        unset($item);

        $user = auth()->user();
        $customers = $user->role === 'customer' 
            ? collect() 
            : $user->b2bCustomers()->orderBy('business_name')->get();

        $activeCustomer = $customer ?? ($user->role === 'customer' ? $user->b2bCustomer : null);
        $assignedPriceList = null;
        $generalTiers = collect();
        $productSpecificTiers = collect();

        if ($activeCustomer && $activeCustomer->b2b_price_list_id) {
            $assignedPriceList = \App\Models\B2bPriceList::find($activeCustomer->b2b_price_list_id);
            if ($assignedPriceList) {
                $generalTiers = \App\Models\B2bPriceListItem::where('b2b_price_list_id', $assignedPriceList->id)
                    ->whereNull('b2b_product_id')
                    ->orderBy('min_quantity', 'asc')
                    ->get();
                $productSpecificTiers = \App\Models\B2bPriceListItem::with('product.brand')
                    ->where('b2b_price_list_id', $assignedPriceList->id)
                    ->whereNotNull('b2b_product_id')
                    ->orderBy('b2b_product_id')
                    ->orderBy('min_quantity', 'asc')
                    ->get();
            }
        }

        return view('agent.cart', compact('cart', 'customers', 'customer', 'assignedPriceList', 'generalTiers', 'productSpecificTiers'));
    }

    public function addToCart(Request $request)
    {
        $request->validate([
            'items' => 'nullable|array',
            'items.*.variant_id' => 'nullable|exists:b2b_product_variants,id',
            'items.*.quantity' => 'nullable|integer|min:0',
            'items.*.delivery_date' => 'nullable|string',
            'variants' => 'nullable|array',
        ]);

        $customer = $this->getSelectedCustomer($request);
        $isEn = $this->isEnglishLocale($customer);
        $cart = session()->get('b2b_cart', []);
        $addedCount = 0;
        $warningMessage = null;
        $giacenzaData = $this->getGiacenzaData();

        $validateStock = function($variant, $deliveryDate, $qtyRequested, $currentCartQty) use ($giacenzaData, &$warningMessage, $isEn) {
            $match = $this->findGiacenzaMatch($variant->product, $giacenzaData);
            if (!$match) return $qtyRequested;
            
            $size = $variant->size ?? '';
            $availableQty = $this->getAvailableStock($match, $size, $deliveryDate);
            
            $totalRequestedQty = $currentCartQty + $qtyRequested;
            
            if ($totalRequestedQty > $availableQty) {
                $qtyToAdd = $availableQty - $currentCartQty;
                if ($qtyToAdd < 0) $qtyToAdd = 0;
                
                $warningMessage = $isEn
                    ? "One or more requested quantities exceeded available stock and were reduced to the maximum available."
                    : "Una o più quantità richieste superavano la giacenza e sono state ridotte al massimo disponibile.";
                return $qtyToAdd;
            }
            
            return $qtyRequested;
        };

        // Nuovo formato items con data di consegna
        if ($request->has('items') && is_array($request->items)) {
            foreach ($request->items as $itemInput) {
                $qty = (int)($itemInput['quantity'] ?? 0);
                if ($qty <= 0) continue;

                $variantId = $itemInput['variant_id'] ?? null;
                if (!$variantId) continue;
                
                $deliveryDate = !empty($itemInput['delivery_date']) ? $itemInput['delivery_date'] : null;

                $variant = \App\Models\B2bProductVariant::with('product.brand')->find($variantId);
                if (!$variant) continue;
                
                $currentCartQty = 0;
                foreach ($cart as $item) {
                    if ($item['variant_id'] == $variantId && ($item['delivery_date'] ?? null) === $deliveryDate) {
                        $currentCartQty = $item['quantity'];
                        break;
                    }
                }
                
                $qty = $validateStock($variant, $deliveryDate, $qty, $currentCartQty);
                if ($qty <= 0) continue;

                $priceDetails = $variant->product->getPriceDetailsForCustomer($customer, $qty);
                $unitPrice = $priceDetails['unit_price'];

                // Cerca se esiste già nel carrello stessa variante + stessa data consegna
                $found = false;
                foreach ($cart as $index => $item) {
                    if ($item['variant_id'] == $variantId && ($item['delivery_date'] ?? null) === $deliveryDate) {
                        $cart[$index]['quantity'] += $qty;
                        // Ricalcola prezzo per nuova quantità cumulativa
                        $newDetails = $variant->product->getPriceDetailsForCustomer($customer, $cart[$index]['quantity']);
                        $cart[$index]['price'] = $newDetails['unit_price'];
                        $found = true;
                        break;
                    }
                }

                if (!$found) {
                    $cart[] = [
                        'variant_id' => $variant->id,
                        'product_id' => $variant->b2b_product_id,
                        'name' => $variant->product->name,
                        'brand' => $variant->product->brand->name,
                        'size' => $variant->size,
                        'color' => $variant->color,
                        'price' => $unitPrice,
                        'quantity' => $qty,
                        'delivery_date' => $deliveryDate,
                    ];
                }
                $addedCount++;
            }
        } 
        // Fallback per vecchio formato
        elseif ($request->has('variants') && is_array($request->variants)) {
            foreach ($request->variants as $varKey => $variantInput) {
                $qty = (int)($variantInput['quantity'] ?? 0);
                if ($qty <= 0) continue;

                $actualVariantId = $variantInput['id'] ?? $varKey;
                $variant = \App\Models\B2bProductVariant::with('product.brand')->find($actualVariantId);
                if (!$variant) continue;
                
                $currentCartQty = 0;
                foreach ($cart as $item) {
                    if ($item['variant_id'] == $actualVariantId && empty($item['delivery_date'])) {
                        $currentCartQty = $item['quantity'];
                        break;
                    }
                }
                
                $qty = $validateStock($variant, null, $qty, $currentCartQty);
                if ($qty <= 0) continue;

                $priceDetails = $variant->product->getPriceDetailsForCustomer($customer, $qty);
                $unitPrice = $priceDetails['unit_price'];

                $found = false;
                foreach ($cart as $index => $item) {
                    if ($item['variant_id'] == $actualVariantId && empty($item['delivery_date'])) {
                        $cart[$index]['quantity'] += $qty;
                        $newDetails = $variant->product->getPriceDetailsForCustomer($customer, $cart[$index]['quantity']);
                        $cart[$index]['price'] = $newDetails['unit_price'];
                        $found = true;
                        break;
                    }
                }

                if (!$found) {
                    $cart[] = [
                        'variant_id' => $variant->id,
                        'product_id' => $variant->b2b_product_id,
                        'name' => $variant->product->name,
                        'brand' => $variant->product->brand->name,
                        'size' => $variant->size,
                        'color' => $variant->color,
                        'price' => $unitPrice,
                        'quantity' => $qty,
                        'delivery_date' => null,
                    ];
                }
                $addedCount++;
            }
        }

        if ($addedCount > 0) {
            // Ricalcola sconti post-add
            $cart = $this->recalculateCartPrices($cart, $customer);

            session()->put('b2b_cart', $cart);
            $this->persistCart($cart);

            if ($warningMessage) {
                return redirect()->route('agent.cart')->with('warning', $warningMessage);
            }

            return redirect()->route('agent.cart')->with('success', $isEn ? 'Products added to cart.' : 'Prodotti aggiunti al carrello.');
        }

        return redirect()->back()->with('error', $isEn ? 'No quantity entered.' : 'Nessuna quantità inserita.');
    }

    public function removeFromCart($index)
    {
        $cart = session()->get('b2b_cart', []);
        $customer = $this->getSelectedCustomer();
        $isEn = $this->isEnglishLocale($customer);

        if (isset($cart[$index])) {
            unset($cart[$index]);
            $cart = array_values($cart);
            
            // Ricalcola i prezzi per l'intero carrello usando le quantità per gruppo di consegna
            $cart = $this->recalculateCartPrices($cart, $customer);

            session()->put('b2b_cart', $cart);
            $this->persistCart($cart);
        }
        return redirect()->back()->with('success', $isEn ? 'Removed from cart.' : 'Rimosso dal carrello.');
    }

    public function updateCart(Request $request)
    {
        $cart = session()->get('b2b_cart', []);
        $customer = $this->getSelectedCustomer($request);
        $isEn = $this->isEnglishLocale($customer);

        $giacenzaData = $this->getGiacenzaData();
        $warningMessage = null;

        $checkAndUpdateQty = function(&$item, $newQty) use ($giacenzaData, &$warningMessage, $isEn) {
            if ($newQty <= 0) {
                $item['quantity'] = 0;
                return;
            }
            
            $product = B2bProduct::find($item['product_id']);
            if (!$product) {
                $item['quantity'] = $newQty;
                return;
            }
            
            $match = $this->findGiacenzaMatch($product, $giacenzaData);
            if ($match) {
                $size = $item['size'] ?? '';
                $deliveryDate = $item['delivery_date'] ?? null;
                $availableQty = $this->getAvailableStock($match, $size, $deliveryDate);
                
                if ($newQty > $availableQty) {
                    $newQty = $availableQty;
                    $warningMessage = $isEn
                        ? "The requested quantity for {$product->name} (Size $size) exceeds available stock ($availableQty pcs)."
                        : "La quantità richiesta per {$product->name} (Taglia $size) supera la giacenza ($availableQty pz).";
                }
            }
            $item['quantity'] = $newQty;
        };

        if ($request->has('index')) {
            $index = $request->input('index');
            if (isset($cart[$index])) {
                $action = $request->input('action');
                if ($action === 'increase') {
                    $checkAndUpdateQty($cart[$index], $cart[$index]['quantity'] + 1);
                } elseif ($action === 'decrease') {
                    if ($cart[$index]['quantity'] > 1) {
                        $cart[$index]['quantity'] -= 1;
                    }
                } elseif ($request->has('quantity')) {
                    $checkAndUpdateQty($cart[$index], (int)$request->input('quantity'));
                }
            }
        } elseif ($request->has('quantities') && is_array($request->quantities)) {
            foreach ($request->quantities as $index => $qty) {
                if (isset($cart[$index])) {
                    $checkAndUpdateQty($cart[$index], (int)$qty);
                }
            }
        }

        // Rimuovi eventuali prodotti a cui è stata azzerata la quantità (es. per mancanza di giacenza)
        $cart = array_filter($cart, fn($item) => $item['quantity'] > 0);
        $cart = array_values($cart);

        // Ricalcola i prezzi per ogni riga in base al cliente ed alla nuova quantità per gruppo
        $cart = $this->recalculateCartPrices($cart, $customer);

        session()->put('b2b_cart', $cart);
        $this->persistCart($cart);

        if ($warningMessage) {
            return redirect()->back()->with('warning', $warningMessage);
        }

        return redirect()->back()->with('success', $isEn ? 'Cart quantities and prices updated.' : 'Quantità e prezzi nel carrello aggiornati.');
    }

    public function checkout()
    {
        $cart = session()->get('b2b_cart', []);
        $customer = $this->getSelectedCustomer();
        $isEn = $this->isEnglishLocale($customer);

        if (empty($cart)) {
            return redirect()->route('agent.catalog')->with('error', $isEn ? 'Your cart is empty.' : 'Il carrello è vuoto.');
        }
        
        $customers = B2bCustomer::all();
        return view('agent.checkout', compact('cart', 'customers'));
    }

    public function processCheckout(Request $request)
    {
        $user = auth()->user();
        $customer = $this->getSelectedCustomer($request);
        $isEn = $this->isEnglishLocale($customer);

        if ($user->role === 'customer') {
            $customerId = $user->b2b_customer_id;
            if (!$customerId) {
                return redirect()->back()->with('error', $isEn ? 'Your account is not associated with any B2B company.' : 'Il tuo account non è associato ad alcuna azienda B2B.');
            }
        } else {
            $request->validate([
                'b2b_customer_id' => [
                    'required',
                    \Illuminate\Validation\Rule::exists('agent_customer', 'b2b_customer_id')->where('user_id', $user->id)
                ],
            ]);
            $customerId = $request->b2b_customer_id;
        }

        $request->validate([
            'internal_reference' => 'required|string|max:100',
            'notes' => 'nullable|string',
            'delivery_group' => 'nullable|string',
        ], [
            'internal_reference.required' => 'Il campo Riferimento Ordine Interno è obbligatorio prima dell\'invio.',
        ]);

        $cart = session()->get('b2b_cart', []);
        if (empty($cart)) return redirect()->route('agent.catalog');

        $deliveryGroup = $request->input('delivery_group', 'all');

        $b2bCustomer = B2bCustomer::find($customerId);

        // Se l'ordine è inviato direttamente dal cliente, assegna l'agent_id dell'agente associato all'azienda
        if ($user->role === 'agent') {
            $agentId = $user->id;
        } else {
            $assignedAgent = $b2bCustomer ? $b2bCustomer->agents()->where('role', 'agent')->first() : null;
            $agentId = $assignedAgent ? $assignedAgent->id : null;
        }

        // 2. Sync with Unified CRM Contact
        $contactId = null;
        if ($b2bCustomer) {
            $contact = \App\Models\Contact::where('email', $b2bCustomer->email)->first();
            if (!$contact) {
                $contact = new \App\Models\Contact();
                $contact->email = $b2bCustomer->email ?? "b2b_" . uniqid() . "@example.com";
            }
            $contact->first_name = $contact->first_name ?? $b2bCustomer->contact_name;
            $contact->last_name = $contact->last_name ?? $b2bCustomer->contact_surname;
            $contact->company_name = $contact->company_name ?? $b2bCustomer->business_name;
            $contact->vat_number = $contact->vat_number ?? $b2bCustomer->vat_number;
            $contact->phone = $contact->phone ?? $b2bCustomer->phone;
            $contact->is_b2b_customer = true;
            $contact->save();
            
            $contactId = $contact->id;
        }

        $agentUser = \App\Models\User::find($agentId);
        $agentName = $agentUser ? trim($agentUser->name . ' ' . $agentUser->surname) : null;
        $custContactName = trim(($b2bCustomer->contact_name ?? '') . ' ' . ($b2bCustomer->contact_surname ?? ''));

        // Creazione di UN UNICO ordine nel portale/database contenente tutti gli articoli del carrello con snapshot dati
        $order = B2bOrder::create([
            'order_group_id' => null,
            'agent_id' => $agentId,
            'agent_name' => $agentName,
            'b2b_customer_id' => $customerId,
            'customer_business_name' => $b2bCustomer->business_name,
            'customer_code' => $b2bCustomer->code,
            'customer_vat_number' => $b2bCustomer->vat_number,
            'customer_contact_name' => $custContactName ?: null,
            'customer_phone' => $b2bCustomer->phone,
            'customer_email' => $b2bCustomer->email,
            'customer_porto' => $b2bCustomer->porto,
            'payment_method' => $b2bCustomer->paymentCondition?->name,
            'price_list_name' => $b2bCustomer->priceList?->name,
            'internal_reference' => $request->internal_reference,
            'status' => 'confirmed',
            'notes' => $request->notes,
            'total_amount' => 0,
        ]);

        if ($contactId) {
            $order->update(['contact_id' => $contactId]);
        }

        $total = 0;
        $totalCartQuantity = array_sum(array_column($cart, 'quantity'));
        $orderProducts = [];

        foreach ($cart as $item) {
            $product = B2bProduct::with('brand')->find($item['product_id']);
            $variant = B2bProductVariant::find($item['variant_id']);
            if ($product) {
                $orderProducts[] = $product;
            }
            $finalUnitPrice = $item['price'];
            $details = null;
            if ($product) {
                $details = $product->getPriceDetailsForCustomer($b2bCustomer, $totalCartQuantity);
                $finalUnitPrice = $details['unit_price'];
            }

            $order->items()->create([
                'b2b_product_id' => $item['product_id'],
                'b2b_product_variant_id' => $item['variant_id'],
                'product_name' => $product?->name,
                'product_code' => $product?->code,
                'brand_name' => $product?->brand?->name,
                'variant_size' => $variant?->size,
                'variant_color' => $variant?->color,
                'base_price' => $product ? (float)$product->price : (float)$finalUnitPrice,
                'discount_rule_summary' => $details['rule_summary'] ?? null,
                'discount_type' => $details['discount_type'] ?? null,
                'discount_value' => $details['discount_value'] ?? null,
                'quantity' => $item['quantity'],
                'price' => $finalUnitPrice,
                'original_quantity' => $item['quantity'],
                'original_price' => $finalUnitPrice,
                'is_modified' => false,
                'delivery_date' => $item['delivery_date'] ?? null,
            ]);
            $total += $finalUnitPrice * $item['quantity'];
        }

        $order->update([
            'total_amount' => $total,
            'price_list_snapshot' => $order->buildPriceListSnapshot($b2bCustomer, $orderProducts),
        ]);
        
        // Genera ed invia via FTP i file CSV per l'ordine (37.csv se 1 sola data, oppure 37_1.csv, 37_2.csv, ... per il gestionale)
        $csvResult = $this->exportOrderToFtpCsv($order);
        $uploadedCsvFiles = $csvResult['uploaded_files'] ?? [];

        // Invio notifica email a Cliente, Agente, email B2B principale (es. b2b@bicap.shop) ed eventuali indirizzi per conoscenza (b2b_order_cc_email)
        try {
            $order->loadMissing('customer.user', 'customer.agents', 'agent', 'items.product.brand', 'items.variant');
            $custEmail = $order->customer?->user?->email ?: $order->customer?->email;
            $agent = $order->agent ?: ($order->customer?->agents ? $order->customer->agents->first() : null);
            $agentEmail = $agent?->email;
            $custLocale = $order->customer?->locale ?: ($order->customer?->user?->locale ?: 'it');
            $custIsEn = $custLocale === 'en';

            $titleCust = $custIsEn 
                ? "B2B Order Confirmation #{$order->id}" 
                : "Conferma Ordine B2B #{$order->id}";

            $titleAgent = $custIsEn 
                ? "New Confirmed B2B Order #{$order->id}" 
                : "Nuovo Ordine B2B Confermato #{$order->id}";

            $titleInternal = "Copia Ordine B2B #{$order->id}";

            $sentEmails = [];

            if (!empty($custEmail)) {
                try {
                    \Illuminate\Support\Facades\Mail::to($custEmail)
                        ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', $titleCust));
                    $sentEmails[] = $custEmail;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("[OrderCreatedMail] Errore invio al cliente {$custEmail} per ordine #{$order->id}: " . $e->getMessage());
                }
            }

            if (!empty($agentEmail) && !in_array(strtolower(trim($agentEmail)), array_map('strtolower', $sentEmails), true)) {
                try {
                    \Illuminate\Support\Facades\Mail::to($agentEmail)
                        ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', $titleAgent));
                    $sentEmails[] = $agentEmail;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("[OrderCreatedMail] Errore invio all'agente {$agentEmail} per ordine #{$order->id}: " . $e->getMessage());
                }
            }

            // Copia a email B2B principale (es. b2b@bicap.shop) e agli indirizzi per conoscenza configurati
            $internalRecipients = \App\Mail\B2bOrderCopy::getInternalCopyRecipients($sentEmails);
            foreach ($internalRecipients as $copyEmail) {
                try {
                    \Illuminate\Support\Facades\Mail::to($copyEmail)
                        ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', $titleInternal));
                    $sentEmails[] = $copyEmail;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("[OrderCreatedMail] Errore invio copia interna a {$copyEmail} per ordine #{$order->id}: " . $e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("[OrderCreatedMail] Errore invio notifica email ordine #{$order->id}: " . $e->getMessage());
        }

        // Svuota completamente il carrello dopo l'invio
        session()->forget('b2b_cart');
        $this->persistCart([]);

        $isEn = app()->getLocale() === 'en';
        $msg = $isEn
            ? "Order #{$order->id} submitted and confirmed successfully."
            : "Ordine #{$order->id} inviato e confermato con successo.";

        if (!empty($uploadedCsvFiles)) {
            $filesStr = implode(', ', $uploadedCsvFiles);
            $msg .= $isEn 
                ? " " . count($uploadedCsvFiles) . " CSV file(s) ({$filesStr}) transmitted to FTP Input folder."
                : " " . count($uploadedCsvFiles) . " file CSV ({$filesStr}) trasmessi nella cartella Input dell'FTP.";
        }

        return redirect()->route('agent.orders')->with('success', $msg);
    }

    public function orders()
    {
        $user = auth()->user();
        if ($user->role === 'admin') {
            $orders = B2bOrder::with('customer', 'agent', 'items')->latest()->get();
        } elseif ($user->role === 'customer') {
            $orders = B2bOrder::where('b2b_customer_id', $user->b2b_customer_id)->with('customer', 'items')->latest()->get();
        } else {
            $customerIds = $user->b2bCustomers()->pluck('b2b_customers.id');
            $orders = B2bOrder::where(function($q) use ($user, $customerIds) {
                $q->where('agent_id', $user->id)
                  ->orWhereIn('b2b_customer_id', $customerIds);
            })->with('customer', 'items')->latest()->get();
        }
        return view('agent.orders', compact('orders'));
    }

    public function orderDetail(B2bOrder $order)
    {
        $user = auth()->user();
        if ($user->role === 'customer') {
            if ($order->b2b_customer_id !== $user->b2b_customer_id) abort(403);
        } elseif ($user->role === 'agent') {
            $customerIds = $user->b2bCustomers()->pluck('b2b_customers.id');
            if ($order->agent_id !== $user->id && !$customerIds->contains($order->b2b_customer_id)) {
                abort(403);
            }
        }
        $order->load('customer', 'items.product', 'items.variant');
        return view('agent.order_detail', compact('order'));
    }

    public function orderPdf(B2bOrder $order)
    {
        $user = auth()->user();
        if ($user->role === 'customer') {
            if ($order->b2b_customer_id !== $user->b2b_customer_id) abort(403);
        } elseif ($user->role === 'agent') {
            $customerIds = $user->b2bCustomers()->pluck('b2b_customers.id');
            if ($order->agent_id !== $user->id && !$customerIds->contains($order->b2b_customer_id)) {
                abort(403);
            }
        }
        $order->load(['agent', 'customer.priceList', 'customer.paymentCondition', 'items.product.brand', 'items.variant']);
        return view('admin.b2b.orders.pdf', compact('order'));
    }

    public function updateOrderNotes(Request $request, B2bOrder $order)
    {
        $user = auth()->user();
        if ($user->role === 'customer') {
            abort(403, 'I clienti non possono modificare le note della sede o dell\'agente.');
        }

        $customerIds = $user->b2bCustomers()->pluck('b2b_customers.id');
        if ($user->role === 'agent' && $order->agent_id !== $user->id && !$customerIds->contains($order->b2b_customer_id)) {
            abort(403, 'Non sei autorizzato a modificare questo ordine.');
        }

        $request->validate([
            'admin_notes' => 'nullable|string',
        ]);

        $oldNotes = (string)($order->admin_notes ?? '');
        $newNotes = (string)($request->admin_notes ?? '');
        $notesChanged = trim($oldNotes) !== trim($newNotes);

        $orderUpdates = [
            'admin_notes' => $request->admin_notes,
        ];

        if ($notesChanged && $order->status !== 'confirmed' && $order->status !== 'cancelled') {
            $orderUpdates['is_modified'] = true;
            $orderUpdates['status'] = 'revision_pending';
        }

        $order->update($orderUpdates);

        // Invio email notifica al cliente ed all'agente
        $sendEmail = $request->input('send_email_to_customer', '1') == '1';
        $emailSent = false;
        $custEmail = null;

        if ($notesChanged && $sendEmail && $order->status !== 'cancelled') {
            $order->loadMissing('customer.user', 'customer.agents', 'agent', 'items.product.brand', 'items.variant');
            $custEmail = $order->customer?->user?->email ?: $order->customer?->email;
            $agent = $order->agent ?: ($order->customer?->agents ? $order->customer->agents->first() : null);
            $agentEmail = $agent?->email;

            if (!empty($custEmail)) {
                try {
                    \Illuminate\Support\Facades\Mail::to($custEmail)
                        ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', 'Rettifica Ordine B2B'));
                    $emailSent = true;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("[OrderNotesMail] Errore invio email rettifica a {$custEmail}: " . $e->getMessage());
                }
            }

            if (!empty($agentEmail)) {
                try {
                    \Illuminate\Support\Facades\Mail::to($agentEmail)
                        ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', 'Rettifica Ordine B2B per Agente'));
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("[OrderNotesMail] Errore invio email rettifica agente {$agentEmail}: " . $e->getMessage());
                }
            }
        }

        $isEn = $this->isEnglishLocale($order->customer);
        $msg = $isEn
            ? "Headquarters message / notes saved successfully for Order #{$order->id}."
            : 'Messaggio / Note della sede salvate con successo per l\'Ordine #' . $order->id . '.';
        if ($notesChanged && $order->status !== 'confirmed' && $order->status !== 'cancelled') {
            $msg .= $isEn ? ' Order placed awaiting customer review.' : ' Ordine posto in attesa di presa visione del cliente.';
        }
        if ($emailSent && !empty($custEmail)) {
            $msg .= $isEn ? " Notification email sent to customer ({$custEmail})." : ' Email di notifica inviata al cliente (' . $custEmail . ').';
        }

        return redirect()->back()->with('success', $msg);
    }

    public function updateOrderItems(Request $request, B2bOrder $order)
    {
        $user = auth()->user();
        if ($user->role === 'customer') {
            abort(403, 'I clienti non possono modificare gli ordini inviati.');
        }

        $customerIds = $user->b2bCustomers()->pluck('b2b_customers.id');
        if ($user->role === 'agent' && $order->agent_id !== $user->id && !$customerIds->contains($order->b2b_customer_id)) {
            abort(403);
        }

        $isEn = $this->isEnglishLocale($order->customer);

        if ($order->status === 'confirmed') {
            return redirect()->back()->with('error', $isEn ? 'A confirmed order submitted to headquarters cannot be modified.' : 'Un ordine già confermato ed inviato alla sede non può più essere modificato.');
        }

        $request->validate([
            'items' => 'nullable|array',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'admin_notes' => 'nullable|string',
        ]);

        $order->load('customer');
        $orderModified = false;

        if ($request->has('items') && is_array($request->items)) {
            $totalOrderQty = (int) array_sum(array_column($request->items, 'quantity'));
            $oldTotalOrderQty = (int) $order->items()->sum('quantity');

            foreach ($request->items as $itemId => $itemData) {
                $orderItem = \App\Models\B2bOrderItem::where('b2b_order_id', $order->id)->where('id', $itemId)->first();
                if ($orderItem) {
                    $origQty = $orderItem->original_quantity ?? $orderItem->quantity;
                    $origPrice = $orderItem->original_price ?? $orderItem->price;

                    $newQty = (int)$itemData['quantity'];
                    $inputPrice = floatval($itemData['price']);
                    $oldQty = (int)$orderItem->quantity;
                    $oldPrice = (float)$orderItem->price;

                    $finalPrice = $inputPrice;

                    // Se la quantità è cambiata, ricalcola il prezzo da listino sulla base della quantità totale dell'ordine
                    if ($newQty !== $oldQty || $totalOrderQty !== $oldTotalOrderQty) {
                        $product = B2bProduct::find($orderItem->b2b_product_id);
                        if ($product && $order->customer) {
                            $expectedOldPrice = $product->getPriceDetailsForCustomer($order->customer, $oldTotalOrderQty)['unit_price'];
                            $expectedNewPrice = $product->getPriceDetailsForCustomer($order->customer, $totalOrderQty)['unit_price'];

                            if (abs($inputPrice - $oldPrice) < 0.001 || abs($inputPrice - $expectedOldPrice) < 0.001) {
                                $finalPrice = $expectedNewPrice;
                            }
                        }
                    }

                    $itemIsModified = ($newQty !== (int)$origQty) || (abs($finalPrice - (float)$origPrice) >= 0.01);
                    if ($itemIsModified) {
                        $orderModified = true;
                    }

                    $orderItem->update([
                        'original_quantity' => $origQty,
                        'original_price' => $origPrice,
                        'quantity' => $newQty,
                        'price' => $finalPrice,
                        'is_modified' => $itemIsModified,
                    ]);
                }
            }
        }

        if ($request->has('delete_items') && is_array($request->delete_items) && count($request->delete_items) > 0) {
            \App\Models\B2bOrderItem::where('b2b_order_id', $order->id)->whereIn('id', $request->delete_items)->delete();
            $orderModified = true;
        }

        $totalAmount = \App\Models\B2bOrderItem::where('b2b_order_id', $order->id)->get()->sum(fn($i) => $i->quantity * $i->price);
        $hasAnyModifiedItem = \App\Models\B2bOrderItem::where('b2b_order_id', $order->id)->where('is_modified', true)->exists();

        $oldNotes = (string)($order->admin_notes ?? '');
        $newNotes = $request->has('admin_notes') ? (string)($request->admin_notes ?? '') : $oldNotes;
        $notesChanged = trim($oldNotes) !== trim($newNotes);

        $isMod = $orderModified || $hasAnyModifiedItem || $notesChanged;

        $orderUpdates = [
            'total_amount' => $totalAmount,
            'is_modified' => $isMod,
            'status' => $isMod ? 'revision_pending' : $order->status,
        ];
        if ($request->has('admin_notes')) {
            $orderUpdates['admin_notes'] = $request->admin_notes;
        }
        $order->update($orderUpdates);

        // Invio notifica email di rettifica al cliente
        $emailSent = false;
        $sendEmail = $request->input('send_email_to_customer', '1') == '1';
        $custEmail = null;

        if ($isMod && $sendEmail) {
            $order->loadMissing('customer.user', 'customer.agents', 'agent', 'items.product.brand', 'items.variant');
            $custEmail = $order->customer?->user?->email ?: $order->customer?->email;
            $agent = $order->agent ?: ($order->customer?->agents ? $order->customer->agents->first() : null);
            $agentEmail = $agent?->email;

            if (!empty($custEmail)) {
                try {
                    \Illuminate\Support\Facades\Mail::to($custEmail)
                        ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', 'Rettifica Ordine B2B'));
                    $emailSent = true;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("[OrderModificationMail] Errore invio email rettifica a {$custEmail}: " . $e->getMessage());
                }
            }

            if (!empty($agentEmail)) {
                try {
                    \Illuminate\Support\Facades\Mail::to($agentEmail)
                        ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', 'Rettifica Ordine B2B per Agente'));
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("[OrderModificationMail] Errore invio email rettifica agente {$agentEmail}: " . $e->getMessage());
                }
            }
        }

        $msg = $isEn
            ? "Modifications for Order #{$order->id} saved successfully! Order placed awaiting customer approval."
            : 'Modifiche dell\'Ordine #' . $order->id . ' salvate con successo! Ordine posto in attesa di approvazione del cliente.';
        if ($emailSent && !empty($custEmail)) {
            $msg .= $isEn ? " Revision notification email sent to customer ({$custEmail})." : ' Email di notifica rettifica inviata al cliente (' . $custEmail . ').';
        }

        return redirect()->back()->with('success', $msg);
    }

    public function acceptOrderModifications(B2bOrder $order)
    {
        $user = auth()->user();
        if ($user->role !== 'customer' || $order->b2b_customer_id !== $user->b2b_customer_id) {
            abort(403, 'Non sei autorizzato ad accettare questo ordine.');
        }

        $order->update(['status' => 'confirmed']);

        // Genera ed invia subito via FTP il file CSV dell'ordine
        $csvResult = $this->exportOrderToFtpCsv($order);

        // Notifica cliente e agente
        $order->loadMissing('customer.user', 'customer.agents', 'agent', 'items.product.brand', 'items.variant');
        $custEmail = $order->customer?->user?->email ?: $order->customer?->email ?: $user->email;
        $agent = $order->agent ?: ($order->customer?->agents ? $order->customer->agents->first() : null);
        $agentEmail = $agent?->email;

        // 1. Notifica al cliente (conferma accettazione e ordine definitivo)
        if (!empty($custEmail)) {
            try {
                \Illuminate\Support\Facades\Mail::to($custEmail)
                    ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', 'Conferma Definitiva Ordine B2B'));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("[OrderAcceptMail] Errore notifica cliente {$custEmail}: " . $e->getMessage());
            }
        }

        // 2. Notifica all'agente commerciale
        if (!empty($agentEmail)) {
            try {
                \Illuminate\Support\Facades\Mail::to($agentEmail)
                    ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', 'Conferma Definitiva Ordine B2B per Agente'));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("[OrderAcceptMail] Errore notifica agente {$agentEmail}: " . $e->getMessage());
            }
        }

        $isEn = $this->isEnglishLocale($order->customer);
        $msg = $isEn
            ? "You have accepted the modifications for Order #{$order->id}. The order has been successfully confirmed."
            : 'Hai accettato le modifiche dell\'Ordine #' . $order->id . '. L\'ordine è stato confermato con successo.';
        if (!empty($csvResult['uploaded'])) {
            $msg .= $isEn ? " File {$csvResult['filename']} transmitted to FTPS Input folder." : ' File ' . $csvResult['filename'] . ' trasmesso nella cartella Input dell\'FTP.';
        }

        return redirect()->back()->with('success', $msg);
    }

    public function rejectOrderModifications(B2bOrder $order)
    {
        $user = auth()->user();
        if ($user->role !== 'customer' || $order->b2b_customer_id !== $user->b2b_customer_id) {
            abort(403, 'Non sei autorizzato a rifiutare questo ordine.');
        }

        $order->update(['status' => 'customer_rejected']);

        // Notifica cliente e agente
        $order->loadMissing('customer.user', 'customer.agents', 'agent', 'items.product.brand', 'items.variant');
        $custEmail = $order->customer?->user?->email ?: $order->customer?->email ?: $user->email;
        $agent = $order->agent ?: ($order->customer?->agents ? $order->customer->agents->first() : null);
        $agentEmail = $agent?->email;

        // 1. Notifica al cliente (conferma rifiuto)
        if (!empty($custEmail)) {
            try {
                \Illuminate\Support\Facades\Mail::to($custEmail)
                    ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', 'Modifiche Ordine B2B Rifiutate'));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("[OrderRejectMail] Errore notifica cliente {$custEmail}: " . $e->getMessage());
            }
        }

        // 2. Notifica all'agente commerciale
        if (!empty($agentEmail)) {
            try {
                \Illuminate\Support\Facades\Mail::to($agentEmail)
                    ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', 'Modifiche Ordine B2B Rifiutate dal Cliente'));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("[OrderRejectMail] Errore notifica agente {$agentEmail}: " . $e->getMessage());
            }
        }

        $isEn = $this->isEnglishLocale($order->customer);
        return redirect()->back()->with('success', $isEn ? "You have rejected the modifications for Order #{$order->id}. The agent has been notified." : 'Hai rifiutato le modifiche dell\'Ordine #' . $order->id . '. L\'agente è stato notificato.');
    }

    public function cancelOrder(Request $request, B2bOrder $order)
    {
        $user = auth()->user();
        if ($user->role === 'customer') {
            abort(403, 'I clienti non possono annullare gli ordini.');
        }

        $customerIds = $user->b2bCustomers()->pluck('b2b_customers.id');
        if ($user->role === 'agent' && $order->agent_id !== $user->id && !$customerIds->contains($order->b2b_customer_id)) {
            abort(403, 'Non sei autorizzato ad annullare questo ordine.');
        }

        $isEn = $this->isEnglishLocale($order->customer);

        if ($order->status === 'confirmed') {
            return redirect()->back()->with('error', $isEn ? "Cannot cancel Order #{$order->id} as it has already been confirmed and transmitted to headquarters." : 'Impossibile annullare l\'ordine #' . $order->id . ' in quanto è già stato confermato ed inviato alla sede.');
        }

        if ($order->status === 'cancelled') {
            return redirect()->back()->with('warning', $isEn ? 'This order has already been cancelled.' : 'Questo ordine è già stato annullato.');
        }

        $order->update(['status' => 'cancelled']);

        // Notifica email di annullamento a cliente ed agente
        $order->loadMissing('customer.user', 'customer.agents', 'agent', 'items.product.brand', 'items.variant');
        $custEmail = $order->customer?->user?->email ?: $order->customer?->email;
        $agent = $order->agent ?: ($order->customer?->agents ? $order->customer->agents->first() : null);
        $agentEmail = $agent?->email;

        // 1. Notifica cliente
        if (!empty($custEmail)) {
            try {
                \Illuminate\Support\Facades\Mail::to($custEmail)
                    ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', 'Annullamento Ordine B2B'));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("[OrderCancelMail] Errore notifica cliente {$custEmail}: " . $e->getMessage());
            }
        }

        // 2. Notifica agente
        if (!empty($agentEmail)) {
            try {
                \Illuminate\Support\Facades\Mail::to($agentEmail)
                    ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', 'Annullamento Ordine B2B per Agente'));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("[OrderCancelMail] Errore notifica agente {$agentEmail}: " . $e->getMessage());
            }
        }

        return redirect()->back()->with('success', $isEn ? "Order #{$order->id} cancelled successfully. Notifications sent to customer and agent." : 'Ordine #' . $order->id . ' annullato con successo. Le notifiche sono state inviate al cliente ed all\'agente.');
    }

    public function confirmOrder(Request $request, B2bOrder $order)
    {
        $user = auth()->user();
        if ($user->role === 'customer') {
            abort(403, 'I clienti non possono confermare gli ordini.');
        }

        $customerIds = $user->b2bCustomers()->pluck('b2b_customers.id');
        if ($user->role === 'agent' && $order->agent_id !== $user->id && !$customerIds->contains($order->b2b_customer_id)) {
            abort(403);
        }

        $isEn = $this->isEnglishLocale($order->customer);

        if ($order->status === 'confirmed') {
            return redirect()->back()->with('error', $isEn ? 'This order has already been confirmed.' : 'Questo ordine è già stato confermato.');
        }

        // VERIFICA DISPONIBILITÀ DI MAGAZZINO REALI PRIMA DELLA CONFERMA ORDINE
        $giacenzaData = $this->getGiacenzaData();
        $order->load('items.product', 'items.variant');

        $insufficientItems = [];

        foreach ($order->items as $item) {
            $product = $item->product;
            $variant = $item->variant;
            if (!$product || !$variant) continue;

            $size = trim($variant->size);
            $reqQty = (int)$item->quantity;
            $deliveryDate = !empty($item->delivery_date) ? trim($item->delivery_date) : null;

            $match = $this->findGiacenzaMatch($product, $giacenzaData);

            if (!$match) {
                $insufficientItems[] = $isEn
                    ? "{$product->name} (Size {$size}): Item not synchronized with warehouse."
                    : "{$product->name} (Taglia {$size}): Articolo non sincronizzato col magazzino.";
                continue;
            }

            $availableStock = $this->getAvailableStock($match, $size, $deliveryDate);
            if ($reqQty > $availableStock) {
                if (empty($deliveryDate)) {
                    $insufficientItems[] = $isEn
                        ? "{$product->name} (Size {$size}): Requested {$reqQty} pcs, Immediate warehouse stock {$availableStock} pcs."
                        : "{$product->name} (Taglia {$size}): Richiesti {$reqQty} pz, Disponibilità immediata in magazzino {$availableStock} pz.";
                } else {
                    $insufficientItems[] = $isEn
                        ? "{$product->name} (Size {$size}): Requested {$reqQty} pcs, Availability for date {$deliveryDate}: {$availableStock} pcs."
                        : "{$product->name} (Taglia {$size}): Richiesti {$reqQty} pz, Disponibilità per la data {$deliveryDate}: {$availableStock} pz.";
                }
            }
        }

        if (!empty($insufficientItems)) {
            $errorMessage = $isEn
                ? "Cannot confirm Order #{$order->id} due to insufficient warehouse stock: " . implode(" | ", $insufficientItems)
                : "Impossibile confermare l'Ordine #" . $order->id . " a causa di giacenze di magazzino insufficienti: " . implode(" | ", $insufficientItems);
            return redirect()->back()->with('error', $errorMessage);
        }

        $order->update(['status' => 'confirmed']);

        // Genera ed invia il file CSV dell'ordine nella cartella Input su FTP
        $csvResult = $this->exportOrderToFtpCsv($order);

        // Invio email di conferma al cliente ed all'agente
        $emailSent = false;
        if ($request->has('send_email_to_customer') || $request->input('send_email_to_customer') == '1') {
            $order->loadMissing('customer.user', 'customer.agents', 'agent', 'items.product.brand', 'items.variant');
            $custEmail = $order->customer?->user?->email ?: $order->customer?->email;
            $agent = $order->agent ?: ($order->customer?->agents ? $order->customer->agents->first() : null);
            $agentEmail = $agent?->email;

            if (!empty($custEmail)) {
                try {
                    \Illuminate\Support\Facades\Mail::to($custEmail)
                        ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', 'Conferma Definitiva Ordine B2B'));
                    $emailSent = true;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("[OrderConfirmMail] Errore invio email cliente {$custEmail}: " . $e->getMessage());
                }
            }

            if (!empty($agentEmail)) {
                try {
                    \Illuminate\Support\Facades\Mail::to($agentEmail)
                        ->send(new \App\Mail\B2bOrderCopy($order, null, 'none', 'Conferma Definitiva Ordine B2B per Agente'));
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("[OrderConfirmMail] Errore invio email agente {$agentEmail}: " . $e->getMessage());
                }
            }
        }

        $msg = $isEn ? "Order #{$order->id} confirmed successfully!" : 'Ordine #' . $order->id . ' confermato con successo!';
        if ($csvResult['uploaded']) {
            $msg .= $isEn ? " File {$csvResult['filename']} transmitted to FTPS Input folder." : ' File ' . $csvResult['filename'] . ' trasmesso nella cartella Input dell\'FTP.';
        }
        if ($emailSent && !empty($custEmail)) {
            $msg .= $isEn ? " Confirmation email sent to customer ({$custEmail})." : ' Email di conferma inviata al cliente (' . $custEmail . ').';
        }

        return redirect()->back()->with('success', $msg);
    }

    public function exportOrderToFtpCsv(B2bOrder $order)
    {
        $order->loadMissing('customer', 'items.product', 'items.variant');
        $giacenzaData = $this->getGiacenzaData();
        
        $storageDir = storage_path('app/orders');
        if (!file_exists($storageDir)) {
            @mkdir($storageDir, 0777, true);
        }

        // Raggruppa gli articoli dell'ordine per data di consegna
        $itemsByDate = [];
        foreach ($order->items as $item) {
            $dKey = !empty($item->delivery_date) ? trim($item->delivery_date) : 'immediate';
            $itemsByDate[$dKey][] = $item;
        }

        // Ordina: 'immediate' per prima, poi le date future in ordine cronologico
        uksort($itemsByDate, function ($a, $b) {
            if ($a === 'immediate') return -1;
            if ($b === 'immediate') return 1;
            return strcmp($a, $b);
        });

        $groupCount = count($itemsByDate);
        $fileIndex = 1;
        $uploadedFiles = [];
        $filenames = [];
        $localPaths = [];
        $allUploaded = true;

        $host = env('FTPS_GIACENZE_HOST', '51.75.145.169');
        $username = env('FTPS_GIACENZE_USERNAME', 'bicapb2b');
        $password = env('FTPS_GIACENZE_PASSWORD', 'lB24RiL=^D');

        $ftpConn = null;
        try {
            $ftpConn = @ftp_ssl_connect($host, 21, 15);
            if (!$ftpConn) {
                $ftpConn = @ftp_connect($host, 21, 15);
            }
            if ($ftpConn) {
                if (@ftp_login($ftpConn, $username, $password)) {
                    @ftp_pasv($ftpConn, true);
                } else {
                    @ftp_close($ftpConn);
                    $ftpConn = null;
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("[ExportOrderCsv] Connessione FTP fallita: " . $e->getMessage());
            $ftpConn = null;
        }

        foreach ($itemsByDate as $groupKey => $groupItems) {
            // Se vi sono più date di consegna, genera 37_1.csv, 37_2.csv, ...
            // Se la data è unica, genera semplicemente 37.csv
            $filename = ($groupCount > 1) ? "{$order->id}_{$fileIndex}.csv" : "{$order->id}.csv";
            $orderNumberForCsv = ($groupCount > 1) ? "{$order->id}_{$fileIndex}" : (string)$order->id;
            $localPath = $storageDir . '/' . $filename;

            $file = @fopen($localPath, 'w');
            if ($file) {
                // Intestazione con codice articolo dal file giacenze e codice cliente
                fputcsv($file, ['CODICE_ARTICOLO', 'DESCRIZIONE', 'TAGLIA', 'QUANTITA', 'DATA_CONSEGNA', 'PREZZO_UNITARIO', 'CODICE_CLIENTE', 'CLIENTE', 'NUMERO_ORDINE', 'RIFERIMENTO_ORDINE_INTERNO'], ';', '"', "\\");

                foreach ($groupItems as $item) {
                    $code = 'N/D';
                    if ($item->product) {
                        $match = $this->findGiacenzaMatch($item->product, $giacenzaData);
                        $code = ($match && !empty($match['raw_code'])) ? $match['raw_code'] : ($item->product->code ?? $item->product->name);
                    }
                    $name = $item->product ? $item->product->name : 'N/D';
                    $size = $item->variant ? $item->variant->size : '';
                    $qty = $item->quantity;
                    $deliveryDate = !empty($item->delivery_date) ? $item->delivery_date : 'Pronta consegna';
                    $price = number_format($item->price, 2, '.', '');
                    $customerCode = $order->customer ? ($order->customer->code ?? '') : '';
                    $customerName = $order->customer ? $order->customer->business_name : 'N/D';
                    $internalRef = $order->internal_reference ?? '';

                    fputcsv($file, [$code, $name, $size, $qty, $deliveryDate, $price, $customerCode, $customerName, $orderNumberForCsv, $internalRef], ';', '"', "\\");
                }
                fclose($file);

                $filenames[] = $filename;
                $localPaths[] = $localPath;

                // Invio FTP nella cartella Input
                $remotePath = "Input/{$filename}";
                if ($ftpConn) {
                    try {
                        if (@ftp_put($ftpConn, $remotePath, $localPath, FTP_BINARY)) {
                            $uploadedFiles[] = $filename;
                            \Illuminate\Support\Facades\Log::info("[ExportOrderCsv] File {$remotePath} inviato con successo su FTP per Ordine #{$order->id}");
                        } else {
                            $allUploaded = false;
                            \Illuminate\Support\Facades\Log::error("[ExportOrderCsv] Fallito caricamento FTP del file {$remotePath}");
                        }
                    } catch (\Throwable $e) {
                        $allUploaded = false;
                        \Illuminate\Support\Facades\Log::error("[ExportOrderCsv] Eccezione caricamento FTP del file {$remotePath}: " . $e->getMessage());
                    }
                } else {
                    $allUploaded = false;
                }
            } else {
                $allUploaded = false;
                \Illuminate\Support\Facades\Log::error("[ExportOrderCsv] Impossibile creare/aprire file {$localPath}");
            }

            $fileIndex++;
        }

        if ($ftpConn) {
            @ftp_close($ftpConn);
        }

        return [
            'local_path' => $localPaths[0] ?? null,
            'local_paths' => $localPaths,
            'filename' => count($filenames) === 1 ? ($filenames[0] ?? '') : implode(', ', $filenames),
            'filenames' => $filenames,
            'uploaded' => $allUploaded && !empty($uploadedFiles),
            'uploaded_files' => $uploadedFiles,
        ];
    }

    public function profile()
    {
        return view('agent.profile', ['user' => auth()->user()]);
    }

    public function pingSync()
    {
        $lastSync = \Illuminate\Support\Facades\Cache::get('b2b_last_giacenze_sync_timestamp');
        $needsSync = !$lastSync || abs(now()->diffInSeconds($lastSync)) >= 60;

        if ($needsSync) {
            \App\Models\B2bProduct::triggerAsyncSync();
        }

        return response()->json([
            'status' => 'ok',
            'synced' => $needsSync,
            'last_sync' => $lastSync ? $lastSync->toIso8601String() : null
        ]);
    }

    public function getGiacenzaData()
    {
        // Controllo e avvio automatico sync non-bloccante se sono passati più di 60 secondi (1 minuto)
        $lastSync = \Illuminate\Support\Facades\Cache::get('b2b_last_giacenze_sync_timestamp');
        if (!$lastSync || abs(now()->diffInSeconds($lastSync)) >= 60) {
            \App\Models\B2bProduct::triggerAsyncSync();
        }

        $csvPath = base_path('Giacenza.csv');
        
        if (!file_exists($csvPath)) {
            return [];
        }
        
        $file = fopen($csvPath, 'r');
        $headers = fgetcsv($file, 0, ';', '"', '\\');
        
        $data = [];
        while (($row = fgetcsv($file, 0, ';', '"', '\\')) !== false) {
            if (count($row) < 4) continue;
            $code = trim($row[0]);
            $name = trim($row[1]);
            $size = trim($row[2]);
            $qty = floatval(str_replace(',', '.', $row[3]));
            $consegna = trim($row[4] ?? '');
            $priceStr = trim($row[5] ?? '');
            $priceFloat = (float)str_replace(',', '.', $priceStr);
            
            if (empty($code)) continue;
            
            $normCode = $this->normalizeCode($code);
            $titolo = trim($row[6] ?? '');
            
            if (!isset($data[$code])) {
                $data[$code] = [
                    'raw_code' => $code,
                    'norm_code' => $normCode,
                    'name' => $name,
                    'price' => $priceFloat,
                    'warehouse_stock' => [],    // Giacenza fisica magazzino (es. 35)
                    'ready_committed' => [],    // Impegnato pronta per taglia (es. 40)
                    'current_stock' => [],      // Netto pronta = warehouse_stock - ready_committed (es. -5)
                    'future_stock' => [],       // date => [ size => qty ]
                    'future_committed' => [],   // date => [ size => qty ] (Impegnato Futuro per data di consegna)
                    'total_qty' => 0
                ];
            } elseif (($data[$code]['price'] ?? 0) <= 0 && $priceFloat > 0) {
                $data[$code]['price'] = $priceFloat;
            }
            
            $titoloLower = strtolower($titolo);
            $isImpegnatoFuturo = str_contains($titoloLower, 'impegnato futuro');
            $isImpegnatoPronta = str_contains($titoloLower, 'impegnato pronta') || ($titoloLower === 'impegnato' && empty($consegna));

            if ($isImpegnatoFuturo) {
                // Impegnato Futuro: non tocca la pronta consegna.
                // Se non ha data di consegna, non viene sottratta alcuna quantità.
                // Se ha data di consegna, viene legato e sottratto solo da quella data.
                if (!empty($consegna)) {
                    if (!isset($data[$code]['future_committed'][$consegna][$size])) {
                        $data[$code]['future_committed'][$consegna][$size] = 0;
                    }
                    $data[$code]['future_committed'][$consegna][$size] += abs($qty);
                    $data[$code]['total_qty'] -= abs($qty);
                }
            } elseif ($isImpegnatoPronta) {
                // Impegnato Pronta: toglie dalla disponibilità pronta consegna
                if (!isset($data[$code]['current_stock'][$size])) {
                    $data[$code]['current_stock'][$size] = 0;
                }
                $data[$code]['current_stock'][$size] -= abs($qty);

                if (!isset($data[$code]['ready_committed'][$size])) {
                    $data[$code]['ready_committed'][$size] = 0;
                }
                $data[$code]['ready_committed'][$size] += abs($qty);
                $data[$code]['total_qty'] -= abs($qty);
            } else {
                // Giacenza ordinaria di magazzino o arrivi futuri
                if (empty($consegna)) {
                    if (!isset($data[$code]['warehouse_stock'][$size])) {
                        $data[$code]['warehouse_stock'][$size] = 0;
                    }
                    $data[$code]['warehouse_stock'][$size] += $qty;

                    if (!isset($data[$code]['current_stock'][$size])) {
                        $data[$code]['current_stock'][$size] = 0;
                    }
                    $data[$code]['current_stock'][$size] += $qty;
                } else {
                    if (!isset($data[$code]['future_stock'][$consegna][$size])) {
                        $data[$code]['future_stock'][$consegna][$size] = 0;
                    }
                    $data[$code]['future_stock'][$consegna][$size] += $qty;
                }
                $data[$code]['total_qty'] += $qty;
            }
        }
        fclose($file);
        return $data;
    }

    /**
     * Calcola la disponibilità effettiva per taglia e tipo consegna:
     * - Pronta consegna (deliveryDate vuota): current_stock netto (giacenza fisica magazzino - impegnato pronta)
     * - Consegna futura: visualizza semplicemente la quantità corrispondente dell'arrivo futuro (meno eventuale Impegnato Futuro)
     */
    public function getAvailableStock($match, $size, $deliveryDate = null): int
    {
        if (!$match) {
            return 0;
        }

        if (empty($deliveryDate)) {
            return max(0, (int)($match['current_stock'][$size] ?? 0));
        }

        $future = 0;
        if (!empty($deliveryDate)) {
            $future = (int)($match['future_stock'][$deliveryDate][$size] ?? 0);
        }

        if ($future <= 0) {
            return 0;
        }

        $futCommitted = (int)($match['future_committed'][$deliveryDate][$size] ?? 0);

        return max(0, $future - $futCommitted);
    }

    public function normalizeCode($code)
    {
        return \App\Models\B2bProduct::normalizeCode($code ?? '');
    }

    public function findGiacenzaMatch($product, $giacenzaData)
    {
        $dbCode = trim($product->code ?? '');
        if (empty($dbCode) || empty($giacenzaData)) {
            return null;
        }

        $dbNorm = $this->normalizeCode($dbCode);
        $cleanDbCode = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $dbCode));
        $cleanDbName = strtoupper(trim($product->name ?? ''));

        // 1. Check if CSV NomeArticolo contains BOTH product name and code
        foreach ($giacenzaData as $code => $data) {
            $csvNameClean = strtoupper($data['name'] ?? '');
            $csvNorm = $data['norm_code'] ?? '';
            if (!empty($cleanDbName) && str_contains($csvNameClean, $cleanDbName) && (str_contains($csvNameClean, $cleanDbCode) || str_contains($csvNorm, $dbNorm))) {
                return $data;
            }
        }

        // 2. Check if CSV NomeArticolo contains exact product name (e.g. "ARCADE LOW", "EASY BROWN")
        foreach ($giacenzaData as $code => $data) {
            $csvNameClean = strtoupper($data['name'] ?? '');
            if (!empty($cleanDbName) && str_contains($csvNameClean, $cleanDbName)) {
                return $data;
            }
        }

        // 3. Exact normalized code match
        foreach ($giacenzaData as $code => $data) {
            if (($data['norm_code'] ?? '') === $dbNorm) {
                return $data;
            }
        }

        // 4. Starts with or Contains code
        foreach ($giacenzaData as $code => $data) {
            $csvNorm = $data['norm_code'] ?? '';
            if (str_starts_with($csvNorm, $dbNorm) || str_starts_with($dbNorm, $csvNorm) || str_contains($csvNorm, $dbNorm)) {
                return $data;
            }
        }

        // 5. Code inside CSV name
        foreach ($giacenzaData as $code => $data) {
            $csvNameClean = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $data['name'] ?? ''));
            if (str_contains($csvNameClean, $cleanDbCode)) {
                return $data;
            }
        }

        return null;
    }

    protected function persistCart($cart)
    {
        if (auth()->check()) {
            \App\Models\B2bCart::updateOrCreate(
                ['user_id' => auth()->id()],
                ['cart_data' => $cart]
            );
        }
    }
}
