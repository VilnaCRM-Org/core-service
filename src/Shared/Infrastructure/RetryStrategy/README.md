# Retry Strategy

`BoundedRetryStrategy` is used on the `failed-domain-events` transport. It gives a transient failure time to pass, and moves every other message to the dead letters.

## Transport Flow

1. `domain-events` handles async domain events. Every subscriber runs, also after another one failed.
2. An event with a failed subscriber moves to `failed-domain-events` at once. It is tried again there without a delay. Only the subscribers that have not finished it run again.
3. `BoundedRetryStrategy` then tries it five more times, after 1, 5, 25, 125 and 300 seconds.
4. Then, or at once after a permanent failure, Messenger routes it to `dead-domain-events`.

## Transient Failures

Examples:

- message broker or network transport failures
- Service unavailable responses
- Timeout-like infrastructure failures
- Unknown runtime exceptions without a permanent root cause

Unknown exceptions are treated as retryable by default to preserve AP behavior.

## Permanent Failures

Permanent failures are not retried. They are routed to the terminal DLQ because retrying them is not expected to make progress.

Current permanent taxonomy:

- `DomainException`
- `InvalidArgumentException`
- `JsonException`
- `LogicException`
- `MessageDecodingFailedException`
- Messenger validation failures
- Symfony serializer exceptions
- Symfony validator failures
- `TypeError`
- `ValueError`

Wrapped failures are inspected through the exception chain, so a `HandlerFailedException` caused by a `TypeError` is treated as permanent.

## Observability

The strategy emits business metrics through `BusinessMetricsEmitterInterface`:

- `RetryAttempts` for retryable failures
- `DlqRouted` for permanent failures and for the last failed attempt

Metric dimensions:

- `Endpoint=Messenger`
- `Operation=retry` or `Operation=dlq`
- `MessageType`
- `ExceptionType`

Metric emission is best effort. A metrics backend failure never changes the retry decision.
