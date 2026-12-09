<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Inscription à la newsletter: a customer (or a new guest customer) who accepts marketing e-mails. */
class NewsletterController extends Controller
{
    public function subscribe(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:190']], [
            'email.*' => 'Saisissez une adresse e-mail valide.',
        ]);
        $email = mb_strtolower(trim($data['email']));

        $customer = Customer::query()->where('email', $email)->first();
        if ($customer) {
            // Same answer whether the address was known or not (no account discovery).
            $customer->forceFill(['accepts_marketing' => true])->save();
        } else {
            Customer::create(['first_name' => '', 'last_name' => '', 'email' => $email, 'accepts_marketing' => true]);
        }

        return back()->with('toast', 'Merci ! Vous êtes inscrit(e) à la newsletter.');
    }
}
