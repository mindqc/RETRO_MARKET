<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WalletTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $rawAmount = (float) $this->amount;
        $entryType = strtoupper((string) ($this->entry_type ?? 'CREDIT'));
        $isOutflow = in_array($entryType, ['DEBIT', 'WITHDRAWAL', 'DISPUTE_CLAWBACK', 'REFUND_DEDUCTION'], true);
        $signedAmount = $isOutflow ? -abs($rawAmount) : abs($rawAmount);

        return [
            'id' => $this->id,
            'wallet_tx_code' => $this->wallet_tx_code,
            'seller_id' => $this->seller_id,
            'order_id' => $this->order_id,
            'escrow_transaction_id' => $this->escrow_transaction_id,
            'bank_account_id' => $this->bank_account_id,
            'entry_type' => $entryType,
            'type' => $entryType,
            'status' => $this->status ?: 'COMPLETED',
            'amount' => $signedAmount,
            'signed_amount' => $signedAmount,
            'absolute_amount' => abs($rawAmount),
            'balance_before' => (float) $this->balance_before,
            'balance_after' => (float) $this->balance_after,
            'description' => $this->description,
            'created_at' => $this->created_at?->toIso8601String(),
            'order' => new OrderResource($this->whenLoaded('order')),
            'escrow_transaction' => new EscrowTransactionResource($this->whenLoaded('escrowTransaction')),
            'bank_account' => new SellerBankAccountResource($this->whenLoaded('bankAccount')),
        ];
    }
}
