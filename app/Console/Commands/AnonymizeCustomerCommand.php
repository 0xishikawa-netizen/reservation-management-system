<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Customer\AnonymizeCustomer;
use App\Models\Customer;
use Illuminate\Console\Command;
use RuntimeException;

final class AnonymizeCustomerCommand extends Command
{
    protected $signature = 'customers:anonymize {member_no : 会員番号} {--force : 確認を省略する}';

    protected $description = '顧客の個人情報を消す(予約・来店・決済の記録は残す。元に戻せない)';

    public function handle(AnonymizeCustomer $anonymize): int
    {
        $customer = Customer::query()->where('member_no', $this->argument('member_no'))->first();

        if ($customer === null) {
            $this->error('該当する顧客がいません。');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('個人情報を消します。元に戻せません。続けますか？')) {
            return self::FAILURE;
        }

        try {
            $anonymize->execute($customer);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('匿名化しました。過去のバックアップには残るため、保持期間の経過で消えることを確認してください。');

        return self::SUCCESS;
    }
}
