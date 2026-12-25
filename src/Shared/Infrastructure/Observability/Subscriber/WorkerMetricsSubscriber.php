<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\Subscriber;

use App\Shared\Infrastructure\Observability\Formatter\PrometheusTextFormatter;
use App\Shared\Infrastructure\Observability\Storage\PrometheusStorageInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

/**
 * Writes the metrics of the message worker to a file, once a second at most.
 *
 * The worker has no port. Another container of its pod serves the file, and the age of the file
 * tells the liveness probe whether the worker still works.
 */
final class WorkerMetricsSubscriber
{
    private int $writtenAt = 0;

    /**
     * @param string $file empty when nothing reads the metrics of this process
     */
    public function __construct(
        private readonly string $file,
        private readonly PrometheusStorageInterface $storage,
        private readonly PrometheusTextFormatter $formatter,
        private readonly Filesystem $filesystem,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger
    ) {
    }

    public function onWorkerRunning(): void
    {
        $now = $this->clock->now()->getTimestamp();
        if ($this->file === '' || $now === $this->writtenAt) {
            return;
        }

        $this->writtenAt = $now;
        try {
            // It replaces the file at once, so no scrape reads half of it.
            $this->filesystem->dumpFile(
                $this->file,
                $this->formatter->format($this->storage->samples())
            );
        } catch (Throwable $exception) {
            $this->logger->error('Failed to write the metrics of the worker', [
                'exception_class' => $exception::class,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
