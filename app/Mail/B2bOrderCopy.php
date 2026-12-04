<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use App\Models\Setting;

class B2bOrderCopy extends Mailable
{
    use Queueable, SerializesModels;

    public $order;
    public $groupOrders;
    public $allItems;
    public $totalAmount;
    public $paymentLink;
    public $paymentMethod;
    public $title;
    public $companyName;
    public $portalUrl;
    public $isEn;

    /**
     * Create a new message instance.
     */
    public function __construct($order, $paymentLink = null, $paymentMethod = 'none', $title = null, $groupOrders = null)
    {
        $this->order = $order;
        $this->order->loadMissing('agent', 'customer.agents', 'customer.user', 'items.product.brand', 'items.variant');

        if ($groupOrders instanceof \Illuminate\Support\Collection) {
            $this->groupOrders = $groupOrders;
        } elseif (is_array($groupOrders)) {
            $this->groupOrders = collect($groupOrders);
        } elseif (!empty($order->order_group_id)) {
            $this->groupOrders = $order->groupOrders();
        } else {
            $this->groupOrders = collect([$order]);
        }

        foreach ($this->groupOrders as $gO) {
            $gO->loadMissing('agent', 'customer.agents', 'customer.user', 'items.product.brand', 'items.variant');
        }

        $this->allItems = $this->groupOrders->flatMap(fn($o) => $o->items);
        $this->totalAmount = $this->groupOrders->sum('total_amount');

        $this->paymentLink = $paymentLink;
        $this->paymentMethod = $paymentMethod;
        $this->isEn = ($order->customer?->user?->locale ?? $order->customer?->locale ?? app()->getLocale()) === 'en';
        
        $orderCount = $this->groupOrders->count();
        $orderIdsStr = $orderCount > 1 
            ? '#' . implode(', #', $this->groupOrders->pluck('id')->toArray())
            : "#{$order->id}";

        if ($title) {
            $this->title = $title;
        } else {
            $this->title = $orderCount > 1
                ? ($this->isEn ? "B2B Orders Confirmation {$orderIdsStr}" : "Riepilogo Ordini B2B {$orderIdsStr}")
                : ($this->isEn ? "B2B Order Confirmation {$orderIdsStr}" : "Riepilogo Ordine B2B {$orderIdsStr}");
        }

        $this->companyName = Setting::where('key', 'mail_from_name')->value('value') ?? config('mail.from.name') ?? 'Calzaturificio 5b';

        if (request() && request()->getHost() && request()->getHost() !== 'localhost') {
            $this->portalUrl = request()->getSchemeAndHttpHost() . request()->getBaseUrl() . '/login';
        } else {
            $this->portalUrl = route('login');
        }
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $orderCount = $this->groupOrders ? $this->groupOrders->count() : 1;
        $orderIdsStr = $orderCount > 1 
            ? '#' . implode(', #', $this->groupOrders->pluck('id')->toArray())
            : "#{$this->order->id}";

        $prefix = $this->title ?? ($this->isEn ? 'B2B Order Confirmation' : 'Riepilogo Ordine B2B');
        $subject = str_contains($prefix, '#') ? $prefix : "{$prefix} {$orderIdsStr}";
        
        if (!empty($this->order->internal_reference)) {
            $subject .= ($this->isEn ? " (Ref: " : " (Rif: ") . "{$this->order->internal_reference})";
        }
        $subject .= " - {$this->companyName}";

        return new Envelope(
            subject: $subject,
        );
    }

    /**
     * Restituisce gli indirizzi email interni (email mittente B2B principale + eventuali indirizzi
     * "per conoscenza" configurati in b2b_order_cc_email) a cui inviare copia degli ordini B2B,
     * escludendo eventuali indirizzi già notificati.
     */
    public static function getInternalCopyRecipients(array $excludeEmails = []): array
    {
        $excluded = array_map(fn($e) => strtolower(trim((string) $e)), array_filter($excludeEmails));
        $candidates = [];

        $b2bMainEmail = Setting::where('key', 'mail_from_address')->value('value') ?: config('mail.from.address');
        if (!empty($b2bMainEmail)) {
            $candidates[] = trim((string) $b2bMainEmail);
        }

        $ccSetting = Setting::where('key', 'b2b_order_cc_email')->value('value');
        if (!empty($ccSetting)) {
            $parts = preg_split('/[,;\s]+/', (string) $ccSetting, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($parts as $part) {
                $candidates[] = trim($part);
            }
        }

        $result = [];
        $seen = $excluded;
        foreach ($candidates as $email) {
            $lower = strtolower($email);
            if ($lower !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && !in_array($lower, $seen, true)) {
                $result[] = $email;
                $seen[] = $lower;
            }
        }

        return $result;
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.order_copy',
        );
    }

    /**
     * Get the attachments for the message.
     */
    public function attachments(): array
    {
        return [];
    }
}
