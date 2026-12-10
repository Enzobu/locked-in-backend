<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The payment and refund statuses of a reservation are mapped to enums
 * (PaymentStatus, RefundStatus) by #105. Rewrites the values those enums do
 * not know (legacy fixture value "payment_failed", statuses of older Stripe API
 * versions…), which Doctrine could no longer load. The columns are unchanged.
 */
final class Version20261210120000 extends AbstractMigration
{
    private const PAYMENT_STATUSES = [
        'none', 'unpaid', 'pending', 'failed', 'unknown',
        'requires_payment_method', 'requires_confirmation', 'requires_action',
        'processing', 'requires_capture', 'canceled', 'succeeded',
    ];

    private const REFUND_STATUSES = [
        'none', 'not_applicable', 'failed', 'unknown',
        'pending', 'requires_action', 'succeeded', 'canceled',
    ];

    public function getDescription(): string
    {
        return 'Normalize reservation payment and refund statuses to the PaymentStatus and RefundStatus enums';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE reservation SET payment_status = 'failed' WHERE payment_status = 'payment_failed'");
        foreach (['payment_status', 'overtime_payment_status'] as $column) {
            $this->addSql(sprintf("UPDATE reservation SET %s = LOWER(TRIM(%1\$s))", $column));
            $this->addSql(sprintf("UPDATE reservation SET %s = 'unknown' WHERE %1\$s NOT IN (%s)", $column, $this->list(self::PAYMENT_STATUSES)));
        }
        $this->addSql('UPDATE reservation SET refund_status = LOWER(TRIM(refund_status))');
        $this->addSql(sprintf("UPDATE reservation SET refund_status = 'unknown' WHERE refund_status NOT IN (%s)", $this->list(self::REFUND_STATUSES)));
    }

    public function down(Schema $schema): void
    {
        // Data normalization only: the previous free-text values are not restored.
    }

    /**
     * @param list<string> $values
     */
    private function list(array $values): string
    {
        return implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));
    }
}
