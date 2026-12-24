<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use ApiPlatform\Symfony\Bundle\Test\Client;
use App\Tests\Support\SqlRecorder;
use App\Tests\Support\TestTenant;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Ulid;

/**
 * Uses enough rows for real pages and for real query plans.
 */
final class CustomerLargeCollectionTest extends BaseApiCase
{
    private const string OTHER_TENANT = '01JKX8XGHV0000000000000002';
    private const string HUNDREDTH = '000000YGN40000000000000000';
    private const string INSERT = <<<'SQL'
        INSERT INTO customers (
            tenant_id, id, initials, email, phone, lead_source,
            confirmed, status_id, type_id, created_at, updated_at
        )
        SELECT :tenant, (lpad(to_hex(:start + n), 12, '0') || '00000000000000000000')::uuid,
            'Initials ' || n, 'customer' || n || '@example.com', 'phone ' || n, 'source ' || n,
            n % 100 = 0, :reference, :reference,
            TIMESTAMPTZ '2026-01-01' + n * INTERVAL '1 hour',
            TIMESTAMPTZ '2026-01-01' + n * INTERVAL '1 hour'
        FROM generate_series(1, :count) AS n
        SQL;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->container->get('doctrine.dbal.default_connection');
        $this->givenReference('customer_statuses', 'common', 1);
        $this->givenReference('customer_types', 'common', 1);
    }

    /**
     * @dataProvider directions
     */
    public function testPagesStayStableWhileCustomersAreAdded(string $direction, int $added): void
    {
        $this->givenCustomers(TestTenant::ID, 1000);
        $client = self::createClient();
        $url = '/api/customers?itemsPerPage=30&order%5Bulid%5D=' . $direction;
        $relation = $direction === 'desc' ? 'next' : 'previous';
        $seen = [];

        while (true) {
            $page = $client->request('GET', $url)->toArray();
            if ($page['member'] === []) {
                break;
            }
            array_push($seen, ...array_column($page['member'], 'initials'));
            $url = $direction === 'desc'
                ? $page['view'][$relation]
                : $this->after(end($page['member'])['ulid']);
            // A new customer at the start of the walk must not move the next pages.
            $this->givenCustomers(TestTenant::ID, 1, $added + count($seen));
        }

        self::assertCount(1000, $seen);
        self::assertCount(1000, array_unique($seen));
        self::assertSame(
            $direction === 'desc' ? 'Initials 1000' : 'Initials 1',
            $seen[0]
        );
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public function directions(): iterable
    {
        yield 'newest first' => ['desc', 5_000_000];
        yield 'oldest first' => ['asc', 1_000];
    }

    /**
     * @dataProvider indexedQueries
     */
    public function testFiltersAndOrdersUseTheirIndex(string $query, string $index): void
    {
        $this->givenCustomers(TestTenant::ID, 5000);
        $this->givenCustomers(self::OTHER_TENANT, 5000, 9_000_000);
        $this->spreadOver('customer_types', 'type');
        $this->spreadOver('customer_statuses', 'status');
        $this->connection->executeStatement('ANALYZE customers, customer_types, customer_statuses');

        $plans = $this->plansOf('/api/customers?' . $query);

        self::assertStringContainsString($index, $plans);
        self::assertStringNotContainsString('Seq Scan on customers', $plans);
    }

    public function testADescendingOrderReadsTheIndexBackwards(): void
    {
        $this->givenCustomers(TestTenant::ID, 5000);
        $this->connection->executeStatement('ANALYZE customers');

        self::assertStringContainsString(
            'Index Scan Backward using idx_customers_lead_source',
            $this->plansOf('/api/customers?order[leadSource]=desc')
        );
    }

    /**
     * The page reads the index in order. The count of all customers still scans the table.
     */
    public function testAnOrderByEmailReadsTheIndex(): void
    {
        $this->givenCustomers(TestTenant::ID, 5000);
        $this->connection->executeStatement('ANALYZE customers');

        $plans = $this->plansOf('/api/customers?order[email]=asc');

        self::assertStringContainsString('Index Scan using uniq_customers_email', $plans);
        self::assertStringContainsString('Presorted Key: c0_.email', $plans);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function indexedQueries(): iterable
    {
        yield 'initials' => ['initials=Initials 5', 'idx_customers_initials'];
        yield 'email' => ['email=customer5@example.com', 'uniq_customers_email'];
        yield 'phone' => ['phone=phone 5', 'idx_customers_phone'];
        yield 'lead source' => ['leadSource=source 5', 'idx_customers_lead_source'];
        yield 'type' => ['type.value=type 15', 'idx_customers_type'];
        yield 'status' => ['status.value=status 15', 'idx_customers_status'];
        yield 'created' => ['createdAt[after]=2026-07-28', 'idx_customers_created_at'];
        yield 'updated' => ['updatedAt[after]=2026-07-28', 'idx_customers_updated_at'];
        yield 'confirmed' => ['confirmed=true', 'idx_customers_confirmed'];
        yield 'cursor' => [
            'order[ulid]=desc&ulid[lt]=' . self::HUNDREDTH,
            'customers_pkey',
        ];
    }

    private function after(string $ulid): string
    {
        return '/api/customers?itemsPerPage=30&order%5Bulid%5D=asc&ulid%5Bgt%5D=' . $ulid;
    }

    private function givenReference(string $table, string $value, int $number): void
    {
        $this->connection->insert($table, [
            'id' => sprintf('00000000-0000-0000-0000-%012d', $number),
            'value' => $value,
        ]);
    }

    private function givenCustomers(string $tenant, int $count, int $start = 1_000_000): void
    {
        $this->connection->executeStatement(
            str_replace(
                ['customer\' || n', '\'Initials \' || n'],
                ['customer\' || (:start - 1000000 + n)', '\'Initials \' || (:start - 1000000 + n)'],
                self::INSERT
            ),
            [
                'tenant' => Ulid::fromString($tenant)->toRfc4122(),
                'start' => $start,
                'reference' => '00000000-0000-0000-0000-000000000001',
                'count' => $count,
            ]
        );
    }

    private function spreadOver(string $table, string $name): void
    {
        for ($hour = 0; $hour < 24; $hour++) {
            $this->givenReference($table, $name . ' ' . $hour, 100 + $hour);
        }

        $this->connection->executeStatement(<<<SQL
            UPDATE customers SET {$name}_id = ('00000000-0000-0000-0000-'
                || lpad((100 + extract(HOUR FROM created_at))::int::text, 12, '0'))::uuid
            SQL);
    }

    private function plansOf(string $url): string
    {
        $client = self::createClient();
        $recorder = $this->recorderOf($client);

        $recorder->start();
        $client->request('GET', $url);
        $queries = $recorder->stop();
        self::assertResponseIsSuccessful();

        $plans = '';
        foreach ($queries as $query) {
            if (str_starts_with($query['sql'], 'SELECT')) {
                $plans .= implode("\n", $this->connection->fetchFirstColumn(
                    'EXPLAIN ' . $query['sql'],
                    array_values($query['params'])
                )) . "\n";
            }
        }

        return $plans;
    }

    private function recorderOf(Client $client): SqlRecorder
    {
        return $client->getContainer()->get(SqlRecorder::class);
    }
}
