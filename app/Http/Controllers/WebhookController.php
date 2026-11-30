<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Services\Manager;
use App\Services\Note;
use App\Services\Razorpay;
use Illuminate\Http\Request;

/** Razorpay: paisa aate hi khabar. Sirf sahi signature wala sandesh maana jata hai. */
class WebhookController extends Controller
{
    public function razorpay(Request $r, Manager $m)
    {
        $raw = $r->getContent();
        if (! Razorpay::validWebhook($raw, $r->header('X-Razorpay-Signature'))) {
            Note::alert('normal', 'Razorpay ke naam se galat-signature wala sandesh aaya aur thukra diya gaya.');
            return response()->json(['ok' => false], 400);
        }
        $j = json_decode($raw, true) ?: [];
        if (($j['event'] ?? '') === 'payment_link.paid') {
            $id = $j['payload']['payment_link']['entity']['id'] ?? null;
            if ($id && ($lead = Lead::where('paylink_id', $id)->orWhere('final_link_id', $id)->first())) {
                $m->markPaid($lead, $id);
            }
        }
        return response()->json(['ok' => true]);
    }
}
