<?php

declare(strict_types=1);

namespace LedgerX\Tests\Integration;

use DomainException;
use LedgerX\Application\PostingService;
use LedgerX\Domain\Direction;
use LedgerX\Domain\JournalDraft;
use LedgerX\Domain\JournalLine;
use LedgerX\Domain\Money;
use PDO;
use PHPUnit\Framework\TestCase;

final class PostingServiceTest extends TestCase
{
    private PDO $pdo;
    private PostingService $service;
    private string $tenantId;
    private string $debitAccount;
    private string $creditAccount;

    protected function setUp(): void
    {
        $dsn = getenv('LEDGERX_TEST_DSN');
        if ($dsn === false || $dsn === '') {
            self::markTestSkipped('Set LEDGERX_TEST_DSN to run PostgreSQL integration tests.');
        }

        $dsn = (string) $dsn;
        $dsn = (string) $dsn;
        $this->pdo = new PDO(
            $dsn,
            getenv('LEDGERX_TEST_USER') ?: 'postgres',
            getenv('LEDGERX_TEST_PASSWORD') ?: 'postgres',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $this->service = new PostingService($this->pdo);
        $this->tenantId = self::uuid();
        $this->debitAccount = self::uuid();
        $this->creditAccount = self::uuid();

        $insert = $this->pdo->prepare(<<<'SQL'
            INSERT INTO accounts (id, tenant_id, account_code, currency, normal_side, status)
            VALUES
                (:debit_id, :tenant_id, :debit_code, 'EUR', 'debit', 'active'),
                (:credit_id, :tenant_id, :credit_code, 'EUR', 'credit', 'active')
            SQL);
        $insert->execute([
            'debit_id' => $this->debitAccount,
            'tenant_id' => $this->tenantId,
            'debit_code' => 'cash-' . bin2hex(random_bytes(4)),
            'credit_id' => $this->creditAccount,
            'credit_code' => 'revenue-' . bin2hex(random_bytes(4)),
        ]);
    }

    public function test_it_posts_a_balanced_journal_and_emits_an_outbox_event(): void
    {
        $draft = $this->draft();
        $result = $this->service->post($this->tenantId, 'order:1001', $draft);

        self::assertTrue($result->created);
        self::assertSame('posted', $this->scalar(
            'SELECT status FROM journals WHERE id = :id',
            ['id' => $result->journalId],
        ));
        self::assertSame('2', (string) $this->scalar(
            'SELECT COUNT(*) FROM journal_lines WHERE journal_id = :id',
            ['id' => $result->journalId],
        ));
        self::assertSame('1', (string) $this->scalar(
            'SELECT COUNT(*) FROM outbox_events WHERE aggregate_id = :id AND event_type = :event',
            ['id' => $result->journalId, 'event' => 'journal.posted'],
        ));
    }

    public function test_same_idempotency_key_returns_the_original_journal(): void
    {
        $draft = $this->draft();
        $first = $this->service->post($this->tenantId, 'order:1002', $draft);
        $second = $this->service->post($this->tenantId, 'order:1002', $draft);

        self::assertTrue($first->created);
        self::assertFalse($second->created);
        self::assertSame($first->journalId, $second->journalId);
    }

    public function test_idempotency_key_cannot_be_reused_for_different_content(): void
    {
        $this->service->post($this->tenantId, 'order:1003', $this->draft(500));

        $this->expectException(DomainException::class);
        $this->service->post($this->tenantId, 'order:1003', $this->draft(700));
    }

    private function draft(int $amount = 500): JournalDraft
    {
        return new JournalDraft('integration-' . bin2hex(random_bytes(4)), [
            new JournalLine($this->debitAccount, new Money($amount, 'EUR'), Direction::Debit),
            new JournalLine($this->creditAccount, new Money($amount, 'EUR'), Direction::Credit),
        ]);
    }

    /** @param array<string, scalar|null> $parameters */
    private function scalar(string $sql, array $parameters): mixed
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchColumn();
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20));
    }
}
