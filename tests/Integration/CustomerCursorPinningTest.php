<?php

declare(strict_types=1);

namespace App\Tests\Integration;

/**
 * Pins the exact identifiers, links and cursors that clients store.
 */
final class CustomerCursorPinningTest extends BaseGraphQLCase
{
    private const string QUERY = <<<'GRAPHQL'
        query ($first: Int!, $after: String) {
          customers(first: $first, after: $after, order: [{ulid: "DESC"}]) {
            totalCount
            edges { cursor node { id type { id } } }
            pageInfo { startCursor endCursor hasNextPage hasPreviousPage }
          }
        }
        GRAPHQL;

    public function testRestLinksWalkTheWholeCollectionWithoutGapsOrRepeats(): void
    {
        $iris = $this->givenCustomers(5);
        $client = self::createClient();
        $url = '/api/customers?itemsPerPage=2&order%5Bulid%5D=desc';
        $seen = [];

        do {
            $page = $client->request('GET', $url)->toArray();
            array_push($seen, ...array_column($page['member'], '@id'));
            $url = $page['view']['next'];
        } while ($page['member'] !== []);

        self::assertSame(array_reverse($iris), $seen);
    }

    public function testRestLinksKeepTheirExactShape(): void
    {
        $iris = $this->givenCustomers(3);
        $url = '/api/customers?itemsPerPage=1&order%5Bulid%5D=desc&ulid%5B%s%5D=%s';

        $page = self::createClient()->request(
            'GET',
            $this->link($url, 'lt', $iris[2])
        )->toArray();

        self::assertSame([$iris[1]], array_column($page['member'], '@id'));
        self::assertSame(2, $page['totalItems']);
        self::assertSame($this->link($url, 'lt', $iris[2]), $page['view']['@id']);
        self::assertSame($this->link($url, 'lt', $iris[1]), $page['view']['next']);
        self::assertSame($this->link($url, 'gt', $iris[1]), $page['view']['previous']);
    }

    /**
     * @behaviour-delta CS-6: these links used to hold numbers instead of the
     * cursor, and the next link led back to the first page. A number is now a
     * malformed cursor, so the links keep the cursor of the client.
     */
    public function testTheLinksOfAnEmptyPageCanBeFollowed(): void
    {
        $iris = $this->givenCustomers(2);
        $url = '/api/customers?itemsPerPage=1&order%5Bulid%5D=desc&ulid%5B%s%5D=%s';
        $client = self::createClient();

        $page = $client->request('GET', $this->link($url, 'lt', $iris[0]))->toArray();

        self::assertSame([], $page['member']);
        self::assertSame($this->link($url, 'lt', $iris[0]), $page['view']['next']);
        self::assertSame($this->link($url, 'gt', $iris[0]), $page['view']['previous']);
        foreach (['next' => [], 'previous' => [$iris[1]]] as $relation => $expected) {
            $followed = $client->request('GET', $page['view'][$relation])->toArray();
            self::assertSame($expected, array_column($followed['member'], '@id'));
        }
    }

    public function testAnEmptyPageWithTwoCursorsKeepsItsOwnAddress(): void
    {
        $iris = $this->givenCustomers(2);
        $url = $this->link('/api/customers?ulid%5B%s%5D=%s', 'gt', $iris[1])
            . $this->link('&ulid%5B%s%5D=%s', 'lt', $iris[0]);

        $page = self::createClient()->request('GET', $url)->toArray();

        self::assertSame([], $page['member']);
        self::assertSame($url, $page['view']['@id']);
    }

    public function testDefaultOrderIsOldestFirst(): void
    {
        $iris = $this->givenCustomers(3);

        $page = self::createClient()->request('GET', '/api/customers')->toArray();

        self::assertSame($iris, array_column($page['member'], '@id'));
    }

    public function testGraphQlCursorsAndIdentifiers(): void
    {
        $iris = $this->givenCustomers(3);

        $first = $this->graphqlRequest(self::QUERY, ['first' => 2])['data']['customers'];
        $second = $this->graphqlRequest(
            self::QUERY,
            ['first' => 2, 'after' => $first['pageInfo']['endCursor']]
        )['data']['customers'];

        self::assertSame(3, $first['totalCount']);
        self::assertSame(['MA==', 'MQ=='], array_column($first['edges'], 'cursor'));
        self::assertSame(
            [$iris[2], $iris[1]],
            array_column(array_column($first['edges'], 'node'), 'id')
        );
        self::assertMatchesRegularExpression(
            '#^/api/customer_types/[0-9A-HJKMNP-TV-Z]{26}$#',
            $first['edges'][0]['node']['type']['id']
        );
        self::assertTrue($first['pageInfo']['hasNextPage']);
        self::assertSame([$iris[0]], array_column(array_column($second['edges'], 'node'), 'id'));
        self::assertFalse($second['pageInfo']['hasNextPage']);
        self::assertTrue($second['pageInfo']['hasPreviousPage']);
    }

    /**
     * @return list<string>
     */
    private function givenCustomers(int $count): array
    {
        $iris = [];
        for ($index = 0; $index < $count; $index++) {
            $iris[] = $this->createEntity('/api/customers', $this->getCustomerData());
            usleep(1500);
        }

        return $iris;
    }

    private function link(string $template, string $operator, string $iri): string
    {
        return str_replace(['%s%5D=%s'], [$operator . '%5D=' . basename($iri)], $template);
    }
}
