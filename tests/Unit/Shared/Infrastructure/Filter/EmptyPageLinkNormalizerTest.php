<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Filter;

use App\Shared\Infrastructure\Filter\EmptyPageLinkNormalizer;
use App\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class EmptyPageLinkNormalizerTest extends UnitTestCase
{
    private const string LINK = '/api/customers?a=1&ulid%5B%s%5D=%s';

    private NormalizerInterface&NormalizerAwareInterface&MockObject $inner;
    private EmptyPageLinkNormalizer $normalizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inner = $this->createMockForIntersectionOfInterfaces([
            NormalizerInterface::class,
            NormalizerAwareInterface::class,
        ]);
        $this->normalizer = new EmptyPageLinkNormalizer($this->inner);
    }

    public function testPutsTheClientCursorIntoTheLinksOfAnEmptyPage(): void
    {
        $page = ['member' => [], 'totalItems' => 0, 'view' => [
            '@id' => $this->link('lt', 'CURSOR'),
            '@type' => 'PartialCollectionView',
            'next' => $this->link('lt', '-29') . '&b=2',
            'previous' => $this->link('gt', '1'),
        ],
        ];

        $this->assertSame(
            ['member' => [], 'totalItems' => 0, 'view' => [
                '@id' => $this->link('lt', 'CURSOR'),
                '@type' => 'PartialCollectionView',
                'next' => $this->link('lt', 'CURSOR') . '&b=2',
                'previous' => $this->link('gt', 'CURSOR'),
            ],
            ],
            $this->normalize($page)
        );
    }

    public function testKeepsBothCursorsInTheIdOfThePage(): void
    {
        $id = $this->link('gt', 'FIRST') . '&ulid%5Blt%5D=SECOND';
        $page = ['member' => [], 'view' => [
            '@id' => $id,
            'next' => $this->link('lt', '1'),
            'previous' => $this->link('gt', '31'),
        ],
        ];

        $this->assertSame(
            ['member' => [], 'view' => [
                '@id' => $id,
                'next' => $this->link('lt', 'FIRST'),
                'previous' => $this->link('gt', 'FIRST'),
            ],
            ],
            $this->normalize($page)
        );
    }

    /**
     * @dataProvider otherPages
     *
     * @param array<string, array|string>|string $page
     */
    public function testKeepsAnyOtherResult(array|string $page): void
    {
        $this->assertSame($page, $this->normalize($page));
    }

    /**
     * @return iterable<string, array{array<string, array|string>|string}>
     */
    public function otherPages(): iterable
    {
        $view = [
            '@id' => $this->link('lt', 'CURSOR'),
            'next' => $this->link('lt', 'LAST'),
        ];

        yield 'a page with items' => [['member' => [['@id' => 'x']], 'view' => $view]];
        yield 'no collection' => [['view' => $view]];
        yield 'an empty page without links' => [['member' => []]];
        yield 'an empty page without a cursor' => [
            ['member' => [], 'view' => [
                '@id' => '/api/customers?page=9',
                'next' => $this->link('lt', '-29'),
            ],
            ],
        ];
        yield 'text' => ['text'];
    }

    public function testAsksTheInnerNormalizerForItsTypes(): void
    {
        $this->inner->expects($this->once())
            ->method('supportsNormalization')
            ->with('data', 'jsonld', ['a' => 'b'])
            ->willReturn(true);
        $this->inner->expects($this->once())
            ->method('getSupportedTypes')
            ->with('jsonld')
            ->willReturn(['object' => true]);

        $this->assertTrue(
            $this->normalizer->supportsNormalization('data', 'jsonld', ['a' => 'b'])
        );
        $this->assertSame(['object' => true], $this->normalizer->getSupportedTypes('jsonld'));
    }

    public function testPassesTheSerializerOn(): void
    {
        $serializer = $this->createMock(NormalizerInterface::class);
        $this->inner->expects($this->once())->method('setNormalizer')->with($serializer);

        $this->normalizer->setNormalizer($serializer);
        (new EmptyPageLinkNormalizer($this->createMock(NormalizerInterface::class)))
            ->setNormalizer($serializer);
    }

    private function link(string $operator, string $cursor): string
    {
        return str_replace(['%s%5D', '=%s'], [$operator . '%5D', '=' . $cursor], self::LINK);
    }

    /**
     * @param array<string, array|string>|string $page
     *
     * @return array<string, array|string>|string
     */
    private function normalize(array|string $page): array|string
    {
        $this->inner->expects($this->once())
            ->method('normalize')
            ->with('data', 'jsonld', ['a' => 'b'])
            ->willReturn($page);

        return $this->normalizer->normalize('data', 'jsonld', ['a' => 'b']);
    }
}
