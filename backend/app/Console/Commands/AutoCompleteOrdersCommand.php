<?php

namespace App\Console\Commands;

use App\Services\Escrow\EscrowReleaseService;
use Illuminate\Console\Command;

class AutoCompleteOrdersCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'orders:auto-complete
                            {--days=3 : Số ngày sau khi giao hàng để tự động hoàn tất theo múi giờ Asia/Ho_Chi_Minh}';

    /**
     * The console command description.
     */
    protected $description = 'Tự động hoàn tất các đơn hàng DELIVERED quá 3 ngày theo múi giờ Asia/Ho_Chi_Minh, giải ngân escrow và thông báo người bán.';

    public function handle(EscrowReleaseService $escrowReleaseService): int
    {
        $days = max(1, (int) ($this->option('days') ?: EscrowReleaseService::AUTO_COMPLETE_DAYS));
        $result = $escrowReleaseService->autoCompleteDeliveredOrdersOlderThan($days);

        $this->info(sprintf(
            'Đã tự động hoàn tất %d đơn hàng DELIVERED trước %s (Asia/Ho_Chi_Minh).',
            $result['auto_completed_count'],
            $result['cutoff']
        ));

        return self::SUCCESS;
    }
}
