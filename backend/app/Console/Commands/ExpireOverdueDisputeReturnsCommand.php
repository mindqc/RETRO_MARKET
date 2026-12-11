<?php

namespace App\Console\Commands;

use App\Services\Escrow\DisputeService;
use Illuminate\Console\Command;

class ExpireOverdueDisputeReturnsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'disputes:expire-returns';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Tự động hủy các yêu cầu trả hàng đã quá hạn (6 ngày) mà người mua chưa gửi trả hàng';

    public function handle(DisputeService $disputeService): int
    {
        $summary = $disputeService->expireOverdueReturns();

        $cancelled = (int) ($summary['cancelled_count'] ?? 0);
        $ids = $summary['cancelled_dispute_ids'] ?? [];
        $idList = empty($ids) ? 'không có' : implode(', ', $ids);

        $this->info("Đã quét khiếu nại quá hạn gửi trả (6 ngày): tự động hủy {$cancelled} hồ sơ (IDs: {$idList}).");

        return self::SUCCESS;
    }
}
