<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Filter;

use ArrayObject;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Keeps the client's own cursor in the links of an empty page.
 *
 * API Platform has no item to take a ULID from there. It reads the cursor of
 * the request as a number and links to pages such as "ulid[lt]=-29", which the
 * ULID filter rejects. Like API Platform, the links use only the first cursor.
 */
final readonly class EmptyPageLinkNormalizer implements
    NormalizerInterface,
    NormalizerAwareInterface
{
    private const CURSOR = '/(?<=[?&]ulid%5B[gl]t%5D=)[^&]*/';

    public function __construct(
        private NormalizerInterface $inner
    ) {
    }

    /**
     * @param array<string, array|string|int|float|bool|object|null> $context
     *
     * @return array<string, array|string|int|float|bool|object|null>|ArrayObject|string|int|float|bool|null
     */
    public function normalize(
        mixed $data,
        ?string $format = null,
        array $context = []
    ): array|ArrayObject|string|int|float|bool|null {
        $page = $this->inner->normalize($data, $format, $context);

        if (is_array($page) && ($page['member'] ?? null) === [] && isset($page['view'])) {
            $page['view'] = $this->withClientCursor($page['view']);
        }

        return $page;
    }

    /**
     * @param array<string, array|string|int|float|bool|object|null> $context
     */
    public function supportsNormalization(
        mixed $data,
        ?string $format = null,
        array $context = []
    ): bool {
        return $this->inner->supportsNormalization($data, $format, $context);
    }

    /**
     * @return array<string, bool|null>
     */
    public function getSupportedTypes(?string $format): array
    {
        return $this->inner->getSupportedTypes($format);
    }

    public function setNormalizer(NormalizerInterface $normalizer): void
    {
        if ($this->inner instanceof NormalizerAwareInterface) {
            $this->inner->setNormalizer($normalizer);
        }
    }

    /**
     * @param array<string, string> $view
     *
     * @return array<string, string>
     */
    private function withClientCursor(array $view): array
    {
        if (preg_match(self::CURSOR, $view['@id'], $cursor) !== 1) {
            return $view;
        }

        return array_replace(
            preg_replace(self::CURSOR, $cursor[0], $view),
            ['@id' => $view['@id']]
        );
    }
}
