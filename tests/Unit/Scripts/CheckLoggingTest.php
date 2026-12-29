<?php

declare(strict_types=1);

namespace App\Tests\Unit\Scripts;

use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * `make logging-guard` against calls that break one rule each.
 */
final class CheckLoggingTest extends UnitTestCase
{
    private const CLASS_WITH = <<<'PHP'
        <?php
        final class Example
        {
            public function __construct(private Psr\Log\LoggerInterface $logger) {}
            public function run(string $id, object $customer, Throwable $error): void
            {
                %s
            }
        }
        PHP;
    private const REFUSED = [
        'interpolated message' => ['$this->logger->info("Customer $id");', 'the message must be fixed text'],
        'joined message' => ["\$this->logger->info('Customer ' . \$id);", 'the message must be fixed text'],
        'message of an exception' => ['$this->logger->info($error->getMessage());', 'the message must be fixed text'],
        'context in a variable' => ["\$this->logger->info('m', \$context);", 'write the context out'],
        'spread context' => ["\$this->logger->info('m', [...\$context]);", 'write every key'],
        'computed key' => ["\$this->logger->info('m', [\$id => 1]);", 'write every key'],
        'address' => ["\$this->logger->info('m', ['email' => \$id]);", 'the key "email" can hold'],
        'name' => ["\$this->logger->info('m', ['first_name' => \$id]);", 'the key "first_name" can hold'],
        'token' => ["\$this->logger->info('m', ['access_token' => \$id]);", 'the key "access_token" can hold'],
        'client address' => ["\$this->logger->info('m', ['client_ip' => \$id]);", 'the key "client_ip" can hold'],
        'body' => ["\$this->logger->info('m', ['request_body' => \$id]);", 'the key "request_body" can hold'],
        'exception text' => ["\$this->logger->info('m', ['why' => \$error->getMessage()]);", 'log the exception or an id'],
        'hidden exception text' => ["\$this->logger->info('m', ['why' => sprintf('%s', \$error->getMessage())]);", 'log the exception or an id'],
        'personal getter' => ["\$this->logger->info('m', ['who' => \$customer?->getEmail()]);", 'log the exception or an id'],
        'text of an exception in a variable' => ['$why = $error->getMessage(); $this->logger->info("m", ["why" => $why]);', 'log the exception or an id'],
        'cast' => ["\$this->logger->info('m', ['why' => (string) \$error]);", 'log the exception or an id'],
        'cast of a cause' => ["\$this->logger->info('m', ['why' => (string) \$error->getPrevious()]);", 'log the exception or an id'],
        'interpolated value' => ["\$this->logger->info('m', ['why' => \"\$error\"]);", 'log the exception or an id'],
        'personal property' => ["\$this->logger->info('m', ['who' => \$customer->email]);", 'log the exception or an id'],
        'personal variable' => ["\$this->logger->info('m', ['who' => \$customerEmail]);", 'log the exception or an id'],
        'header' => ["\$this->logger->info('m', ['x' => \$request->headers->get('Authorization')]);", 'log the exception or an id'],
        'key in camel case' => ["\$this->logger->info('m', ['customerEmail' => \$id]);", 'the key "customerEmail" can hold'],
        'key with more words' => ["\$this->logger->info('m', ['email_address' => \$id]);", 'the key "email_address" can hold'],
        'hash of an address' => ["\$this->logger->info('m', ['x' => \$command->dedupeKey()]);", 'log the exception or an id'],
        'logger of a getter' => ["\$this->getLogger()->info('m' . \$id);", 'the message must be fixed text'],
        'renamed logger' => ['$log = $this->logger;', 'a logger needs a name'],
        'stderr' => ['fwrite(STDERR, $id);', 'through the logger only'],
        'stream' => ["file_put_contents('php://stderr', \$id);", 'through the logger only'],
        'dump' => ["\$this->logger->info('m', ['what' => json_encode(\$customer)]);", 'log the exception or an id'],
        'no code' => ["\$this->logger->warning('m', ['id' => \$id]);", 'needs an "error_code"'],
        'no context' => ["\$this->logger->error('m');", 'needs an "error_code"'],
        'log without code' => ["\$this->logger->log('error', 'm');", 'needs an "error_code"'],
        'computed code' => ["\$this->logger->error('m', ['error_code' => \$id]);", 'needs an "error_code"'],
        'unknown code' => ["\$this->logger->error('m', ['error_code' => 'made_up']);", 'does not explain the code made_up'],
        'computed level' => ["\$this->logger->\$id('m');", 'name the level'],
        'past the logger' => ["error_log('m');", 'through the logger only'],
        'syntax error' => ['$this->logger->;', 'Syntax error'],
    ];

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/check-logging-' . bin2hex(random_bytes(6));
        (new Filesystem())->mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
        parent::tearDown();
    }

    public function testEachBrokenRuleIsRefused(): void
    {
        foreach (self::REFUSED as $case => [$statement]) {
            $this->write($case, sprintf(self::CLASS_WITH, $statement));
        }
        $process = $this->check();

        self::assertSame(1, $process->getExitCode());
        foreach (self::REFUSED as $case => [, $reason]) {
            self::assertMatchesRegularExpression(
                sprintf('~/%s\.php:.*%s~', $case, preg_quote($reason, '~')),
                $process->getOutput(),
                $case
            );
        }
    }

    public function testALoggerWithAnotherNameIsRefused(): void
    {
        $this->write('log', '<?php function run(LoggerInterface $log): void {}');

        self::assertStringContainsString('the logger $log needs a name', $this->check()->getOutput());

        $this->write('log', '<?php class A { private ?LoggerInterface $a; private \Psr\Log\LoggerInterface|null $audit; }');
        $output = $this->check()->getOutput();

        self::assertStringContainsString('the logger $a needs a name', $output);
        self::assertStringContainsString('the logger $audit needs a name', $output);
    }

    public function testSafeCallsPass(): void
    {
        $this->write('safe', sprintf(self::CLASS_WITH, implode("\n", [
            "\$this->logger->info('Customer loaded', ['customer_id' => \$id, 'event_name' => 'x']);",
            "\$this->logger->error('m', ['error_code' => 'cache_unavailable', 'exception' => \$error]);",
            "\$this->logger->log('error', 'm', ['error_code' => 'kafka_client']);",
            '$error->getMessage();',
            "\$this->logger->info('m', ['tenant_id' => (string) \$this->resolver->resolve()]);",
            "\$policy = \$this->lookup(\$email); \$this->logger->info('m', ['family' => \$policy['family']]);",
            "\$why = \$error->getMessage(); \$why = 'x'; \$this->logger->info('m', ['why' => \$why]);",
        ])));
        $process = $this->check();

        self::assertSame('', $process->getOutput());
        self::assertSame(0, $process->getExitCode());
    }

    private function write(string $name, string $source): void
    {
        (new Filesystem())->dumpFile($this->directory . '/' . $name . '.php', $source);
    }

    private function check(): Process
    {
        $script = dirname(__DIR__, 3) . '/scripts/check-logging.php';
        $process = new Process([(string) (new PhpExecutableFinder())->find(), $script, $this->directory]);
        $process->run();

        return $process;
    }
}
