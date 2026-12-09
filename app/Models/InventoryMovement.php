<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    protected $fillable = ['variant_id', 'change', 'stock_after', 'reason', 'order_id', 'user_id'];

    public const REASONS = [
        'manual' => 'Modification manuelle',
        'order' => 'Commande',
        'cancel' => 'Annulation',
        'refund' => 'Remboursement',
        'import' => 'Import',
        'order_edit' => 'Modification de commande',
        'return' => 'Retour',
        'sync' => 'Tâche planifiée',
    ];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
