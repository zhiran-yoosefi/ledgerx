<?php

declare(strict_types=1);

namespace LedgerX\Application;

use DomainException;
use LedgerX\Domain\JournalDraft;
use LedgerX\Domain\JournalLine;
use PDO;
use RuntimeException;
use Throwable;

final readonly class PostingService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') {
            throw new \\InvalidArgumentException('LEDGERX requires the PDO PostgreSQL driver.');
        }

        $this->pdo = $pdo;
    }

    public function post(
        string $tenantId,
        string $idempotencyKey,
        JournalDraft $draft,
    ): PostingResult {
        if (self::isUuid($tenantId) === false || trim($idempotencyKey) === '') {
            throw new \InvalidArgumentException('A valid tenant UUID and idempotency key are required.');
        }
        if ($this->pdo->inTransaction()) {
            throw new RuntimeException('PostingService must own the transaction boundary.');
        }

        $draft->assertBalanced();
        $digest = $this->requestDigest($draft);

        $this->pdo->beginTransaction();
        try {
            $existing = $this->findByIdempotencyKey($tenantId, $idempotencyKey);
            if ($existing !== null) {
                if (hash_equals($existing['request_digest_hex'], bin2hex($digest)) === false) {
                    throw new DomainException('Idempotency key was already used for a different journal.');
                }

                $this->pdo->commit();

                return new PostingResult($existing['id'], false);
            }

            $this->lockAndValidateAccounts($tenantId, $draft);

            $journalId = self::uuid();
            $insert = $this->pdo->prepare(<<<'SQL'
                INSERT INTO journals (
                    id, tenant_id, reference, status, idempotency_key, request_digest
                ) VALUES (
                    :id, :tenant_id, :reference, 'draft', :idempotency_key, decode(:request_digest_hex, 'hex')
                )
                ON CONFLICT (tenant_id, idempotency_key) DO NOTHING
                RETURNING id
                SQL);
            $insert->bindValue('id', $journalId);
            $insert->bindValue('tenant_id', $tenantId);
            $insert->bindValue('reference', $draft->reference);
            $insert->bindValue('idempotency_key', $idempotencyKey);
            $insert->bindValue('request_digest_hex', bin2hex($digest));
            $insert->execute();

            $insertedId = $insert->fetchColumn();
            if ($insertedId === false) {
                $existing = $this->findByIdempotencyKey($tenantId, $idempotencyKey);
                if ($existing === null || hash_equals($existing['request_digest_hex'], bin2hex($digest)) === false) {
                    throw new DomainException('Idempotency key conflicts with an existing journal.');
                }

                $this->pdo->commit();

                return new PostingResult($existing['id'], false);
            }

            $lineInsert = $this->pdo->prepare(<<<'SQL'
                INSERT INTO journal_lines (
                    tenant_id, journal_id, account_id, currency, direction, amount_minor
                ) VALUES (
                    :tenant_id, :journal_id, :account_id, :currency, :direction, :amount_minor
                )
                SQL);

            foreach ($draft->lines as $line) {
                $lineInsert->execute([
                    'tenant_id' => $tenantId,
                    'journal_id' => $journalId,
                    'account_id' => $line->accountId,
                    'currency' => $line->amount->currency,
                    'direction' => $line->direction->value,
                    'amount_minor' => $line->amount->minorUnits,
                ]);
            }

            $post = $this->pdo->prepare(<<<'SQL'
                UPDATE journals
                SET status = 'posted', posted_at = clock_timestamp()
                WHERE id = :id AND tenant_id = :tenant_id AND status = 'draft'
                SQL);
            $post->execute(['id' => $journalId, 'tenant_id' => $tenantId]);

            if ($post->rowCount() !== 1) {
                throw new RuntimeException('Journal could not transition to posted.');
            }

            $this->appendOutboxEvent($tenantId, $journalId, $draft);

            $this->pdo->commit();

            return new PostingResult($journalId, true);
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }

    /** @return array{id: string, request_digest_hex: string}|null */
    private function findByIdempotencyKey(string $tenantId, string $key): ?array
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            SELECT id, encode(request_digest, 'hex') AS request_digest_hex
            FROM journals
            WHERE tenant_id = :tenant_id AND idempotency_key = :idempotency_key
            FOR UPDATE
            SQL);
        $statement->execute(['tenant_id' => $tenantId, 'idempotency_key' => $key]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        return ['id' => (string) $row['id'], 'request_digest_hex' => (string) $row['request_digest_hex']];
    }

    private function lockAndValidateAccounts(string $tenantId, JournalDraft $draft): void
    {
        $accountIds = array_values(array_unique(array_map(
            static fn (JournalLine $line): string => $line->accountId,
            $draft->lines,
        )));
        foreach ($accountIds as $accountId) {
            if (self::isUuid($accountId) === false) {
                throw new \InvalidArgumentException('Journal account identifiers must be UUIDs.');
            }
        }

        sort($accountIds, SORT_STRING);
        $placeholders = [];
        $parameters = ['tenant_id' => $tenantId];
        foreach ($accountIds as $index => $accountId) {
            $placeholder = sprintf('account_%s', $index);
            $placeholders[] = sprintf(':%s', $placeholder);
            $parameters[$placeholder] = $accountId;
        }

        $statement = $this->pdo->prepare(
            sprintf(
                'SELECT id, currency, status FROM accounts WHERE tenant_id = :tenant_id AND id IN (%s) ORDER BY id FOR UPDATE',
                implode(', ', $placeholders),
            ),
        );
        $statement->execute($parameters);
        $accounts = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $account) {
            $accounts[(string) $account['id']] = [
                'currency' => trim((string) $account['currency']),
                'status' => (string) $account['status'],
            ];
        }

        if (count($accounts) !== count($accountIds)) {
            throw new DomainException('One or more accounts do not belong to this tenant.');
        }

        foreach ($draft->lines as $line) {
            $account = $accounts[$line->accountId] ?? throw new DomainException('Account is not available in the locked tenant scope.');
            if ($account['status'] !== 'active') {
                throw new DomainException('Closed accounts cannot receive new journal lines.');
            }
            if ($account['currency'] !== $line->amount->currency) {
                throw new DomainException('Journal line currency does not match its account.');
            }
        }
    }

    private function appendOutboxEvent(string $tenantId, string $journalId, JournalDraft $draft): void
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            INSERT INTO outbox_events (
                id, tenant_id, aggregate_type, aggregate_id, event_type, payload
            ) VALUES (
                :id, :tenant_id, 'journal', :aggregate_id, 'journal.posted', CAST(:payload AS jsonb)
            )
            SQL);
        $statement->execute([
            'id' => self::uuid(),
            'tenant_id' => $tenantId,
            'aggregate_id' => $journalId,
            'payload' => json_encode([
                'journal_id' => $journalId,
                'reference' => $draft->reference,
                'line_count' => count($draft->lines),
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    private function requestDigest(JournalDraft $draft): string
    {
        $lines = [];
        foreach ($draft->lines as $line) {
            $lines[] = [
                'account_id' => $line->accountId,
                'currency' => $line->amount->currency,
                'amount_minor' => $line->amount->minorUnits,
                'direction' => $line->direction->value,
            ];
        }

        return hash('sha256', json_encode([
            'reference' => $draft->reference,
            'lines' => $lines,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), true);
    }

    private static function isUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value) === 1;
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }
}
