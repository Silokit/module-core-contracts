<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Ledger;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;

/**
 * Contract rule `ledger.balance`: at least two positive lines, each in its account's currency,
 * with debits equal to credits for every currency. Posting is module-ecommerce's job.
 */
final class JournalRules
{
    /**
     * @param list<JournalLine> $lines
     * @param array<string, string> $accountCurrencies account_id => currency code
     */
    public static function assertBalanced(array $lines, array $accountCurrencies): void
    {
        if (\count($lines) < 2) {
            throw ContractViolation::validation('A journal needs at least two lines.');
        }

        $net = [];
        foreach ($lines as $line) {
            if ($line->amount->isZero()) {
                throw ContractViolation::validation('Journal lines must be positive.');
            }
            $currency = $line->amount->currency->code;
            if (!isset($accountCurrencies[$line->accountId])) {
                throw ContractViolation::validation('Unknown account.');
            }
            if ($accountCurrencies[$line->accountId] !== $currency) {
                throw new ContractViolation(ErrorCode::CurrencyMismatch, 'Line currency differs from its account.');
            }
            $signed = $line->direction === Direction::Debit ? $line->amount->minor : -$line->amount->minor;
            $net[$currency] = bcadd($net[$currency] ?? '0', (string) $signed, 0);
        }

        foreach ($net as $sum) {
            if ($sum !== '0') {
                throw new ContractViolation(ErrorCode::LedgerUnbalanced, 'Debits and credits differ for a currency.');
            }
        }
    }
}
