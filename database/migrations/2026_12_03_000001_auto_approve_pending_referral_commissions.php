<?php

use App\Models\ReferralCommission;
use App\Services\WalletService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $wallet = app(WalletService::class);

        ReferralCommission::query()
            ->where('status', 'pending')
            ->orderBy('id')
            ->chunkById(100, function ($commissions) use ($wallet) {
                foreach ($commissions as $commission) {
                    $wallet->approveCommission(
                        $commission,
                        null,
                        'Automatically approved during the immediate commission rollout.'
                    );
                }
            });
    }

    public function down(): void
    {
        throw new LogicException('Approved commissions cannot be safely reverted after wallet activity.');
    }
};
