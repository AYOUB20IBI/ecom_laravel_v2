<?php

namespace App\Actions\GiftCards;

use App\Models\ActivityLog;
use App\Models\GiftCard;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only way to issue a gift card or move its balance (cents, row locked, one transaction each).
 */
class AdjustGiftCard
{
    public const MAX_VALUE = 10_000_000; // 100 000 MAD

    /** @return array{0: GiftCard, 1: string} the card and its full code (shown once) */
    public function issue(int $value, ?int $customerId = null, ?string $expiresOn = null, ?string $note = null, ?string $code = null): array
    {
        if ($value <= 0 || $value > self::MAX_VALUE) {
            throw ValidationException::withMessages(['initialValue' => 'Montant invalide.']);
        }
        $code = $code !== null && $code !== '' ? GiftCard::normalize($code) : GiftCard::generateCode();
        if (strlen($code) < 8 || strlen($code) > 20) {
            throw ValidationException::withMessages(['code' => 'Le code doit contenir entre 8 et 20 lettres ou chiffres.']);
        }
        if (GiftCard::query()->where('code_hash', GiftCard::hash($code))->exists()) {
            throw ValidationException::withMessages(['code' => 'Ce code existe déjà.']);
        }

        $card = DB::transaction(function () use ($value, $customerId, $expiresOn, $note, $code) {
            $card = GiftCard::create([
                'code_hash' => GiftCard::hash($code),
                'last_characters' => substr($code, -4),
                'initial_value' => $value,
                'balance' => $value,
                'customer_id' => $customerId,
                'expires_on' => $expiresOn ?: null,
                'note' => $note ?: null,
                'user_id' => auth()->id(),
            ]);
            $card->transactions()->create(['amount' => $value, 'note' => 'Carte émise', 'user_id' => auth()->id()]);
            ActivityLog::record('gift_card.created', $card, ['value' => $value]);

            return $card;
        });

        return [$card, $code];
    }

    /** Credit (+) or debit (−) the balance; never below zero. */
    public function adjust(GiftCard $card, int $amount, ?string $note = null, ?int $orderId = null): GiftCard
    {
        if ($amount === 0 || abs($amount) > self::MAX_VALUE) {
            throw ValidationException::withMessages(['adjustAmount' => 'Montant invalide.']);
        }

        return DB::transaction(function () use ($card, $amount, $note, $orderId) {
            $card = GiftCard::query()->lockForUpdate()->findOrFail($card->id);
            if ($card->disabled_at) {
                throw ValidationException::withMessages(['adjustAmount' => 'Cette carte est désactivée.']);
            }
            if ($card->balance + $amount < 0) {
                throw ValidationException::withMessages(['adjustAmount' => 'Le solde ne peut pas devenir négatif (solde : '.Money::format($card->balance).').']);
            }
            if ($card->balance + $amount > self::MAX_VALUE) {
                throw ValidationException::withMessages(['adjustAmount' => 'Solde trop élevé.']);
            }

            $before = $card->balance;
            $card->update(['balance' => $card->balance + $amount]);
            $card->transactions()->create(['amount' => $amount, 'note' => $note ?: null, 'order_id' => $orderId, 'user_id' => auth()->id()]);
            ActivityLog::record('gift_card.adjusted', $card, ['balance' => [$before, $card->balance], 'note' => $note]);

            return $card;
        }, 3);
    }
}
