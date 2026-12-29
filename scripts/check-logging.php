#!/usr/bin/env php
<?php

declare(strict_types=1);

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

/**
 * The rules of docs/security.md, "Safe Logging", for every logger call in src/:
 *
 *   1. the message is fixed text, and the context is written out at the call;
 *   2. no key holds an e-mail address, a name, a token, an address of a client or a body;
 *   3. no value is the text of an exception, a stack trace, a dump of an object, a joined text or a
 *      variable or property that is named like personal data;
 *   4. a warning or an error has a stable `error_code`, which docs/operational.md explains;
 *   5. nothing writes to the log past the logger, and a logger is called by a name that ends in "logger".
 *
 * It follows a value through the variables of one function, not further. LogRedactor is the net below.
 */
final class LoggingRules extends NodeVisitorAbstract
{
    private const LEVELS = [
        'debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency', 'log',
    ];
    private const WITHOUT_CODE = ['debug', 'info', 'notice'];
    private const FORBIDDEN_KEY = '/(?:^|_)(?:error|message|trace|e?mail(?:_\w+)?|phone(?:_\w+)?|dedupe_key|jwt|credentials?|initials|(?:first|last|full|user)_?name'
        . '|password|secret|token|authorization|cookie|ip|(?:client|remote)_(?:ip|addr|address)|request|response|body|payload'
        . '|content|headers|query|cache_key|url|uri)$|^name$/i';
    /** Names of variables and properties, in snake case. */
    private const FORBIDDEN_NAME = '/(?:^|_)(?:e?mail(?:_\w+)?|phone(?:_\w+)?|initials|password|secret|token|jwt|credentials?|authorization'
        . '|cookies?|headers?|body|payload|(?:first|last|full|user)_?name|client_ip)$/';
    private const FORBIDDEN_METHODS = [
        'getmessage', 'gettrace', 'gettraceasstring', 'getcontent', 'getrequesturi', 'geturi', 'getquerystring',
        'getclientip', 'getclientips', 'getemail', 'getphone', 'getinitials', 'getpassword', '__tostring', 'toarray',
        'toprimitives', 'jsonserialize', 'dedupekey',
    ];
    private const DUMPS = ['json_encode', 'serialize', 'var_export', 'print_r', 'get_object_vars', 'iterator_to_array'];
    private const PAST_THE_LOGGER = [
        'error_log', 'syslog', 'trigger_error', 'var_dump', 'print_r', 'dump', 'dd', 'debug_print_backtrace',
    ];

    private const STREAMS = ['php://stderr', 'php://stdout', 'php://output'];

    /** @var list<string> */
    private array $violations = [];
    /** @var array<string, true> the variables of this function that hold such a text */
    private array $unsafe = [];

    public function __construct(private readonly string $path, private readonly string $runbook)
    {
    }

    /**
     * @return list<string>
     */
    public function violations(): array
    {
        return $this->violations;
    }

    public function enterNode(Node $node): null
    {
        if ($node instanceof Node\Expr\FuncCall && in_array($this->functionName($node), self::PAST_THE_LOGGER, true)) {
            $this->refuse($node, 'write to the log through the logger only');
        }
        if (($node instanceof Node\Expr\ConstFetch && in_array($node->name->toString(), ['STDERR', 'STDOUT'], true))
            || ($node instanceof Node\Scalar\String_ && in_array(strtolower($node->value), self::STREAMS, true))) {
            $this->refuse($node, 'write to the log through the logger only');
        }
        if ($node instanceof Node\Stmt\ClassMethod || $node instanceof Node\Stmt\Function_) {
            $this->unsafe = [];
        }
        if ($node instanceof Node\Expr\Assign) {
            $this->checkAssignment($node);
        }
        if ($node instanceof Node\Expr\MethodCall || $node instanceof Node\Expr\NullsafeMethodCall) {
            $this->checkCall($node);
        }

        return null;
    }

    private function checkAssignment(Node\Expr\Assign $assign): void
    {
        if ($this->isLogger($assign->expr) && ! $this->isLogger($assign->var)) {
            $this->refuse($assign, 'a logger needs a name that ends in "logger"');
        }
        if ($assign->var instanceof Node\Expr\Variable && is_string($assign->var->name)) {
            unset($this->unsafe[$assign->var->name]);
            if ($this->isUnsafe($assign->expr, true)) {
                $this->unsafe[$assign->var->name] = true;
            }
        }
    }

    private function checkCall(Node\Expr\MethodCall|Node\Expr\NullsafeMethodCall $call): void
    {
        $level = $call->name instanceof Node\Identifier ? $call->name->toLowerString() : '';
        if (! $this->isLogger($call->var)) {
            return;
        }
        if (! in_array($level, self::LEVELS, true)) {
            $this->refuse($call, 'name the level at the call');

            return;
        }
        $first = $level === 'log' ? 1 : 0;
        $arguments = $call->args;
        if (! ($arguments[$first]->value ?? null) instanceof Node\Scalar\String_) {
            $this->refuse($call, 'the message must be fixed text, values go into the context');
        }
        $this->checkContext($call, $arguments[$first + 1]->value ?? null, ! in_array($level, self::WITHOUT_CODE, true));
    }

    private function checkContext(Node\Expr $call, ?Node\Expr $context, bool $needsCode): void
    {
        if ($context !== null && ! $context instanceof Node\Expr\Array_) {
            $this->refuse($call, 'write the context out at the call');

            return;
        }
        $code = null;
        foreach ($context->items ?? [] as $item) {
            if ($item->unpack || ! $item->key instanceof Node\Scalar\String_) {
                $this->refuse($item, 'write every key of the context out');

                continue;
            }
            if (preg_match(self::FORBIDDEN_KEY, $this->snake($item->key->value)) === 1) {
                $this->refuse($item, sprintf('the key "%s" can hold personal data or a secret', $item->key->value));
            }
            if ($item->key->value === 'error_code') {
                $code = $item->value;
            }
            $this->checkValue($item->value);
        }
        if ($needsCode) {
            $this->checkCode($call, $code);
        }
    }

    private function checkCode(Node\Expr $call, ?Node\Expr $code): void
    {
        if (! $code instanceof Node\Scalar\String_ || preg_match('/^[a-z]+(?:_[a-z]+)+$/D', $code->value) !== 1) {
            $this->refuse($call, 'a warning or an error needs an "error_code" as fixed text, such as cache_unavailable');

            return;
        }
        if (! str_contains($this->runbook, '| `' . $code->value . '`')) {
            $this->refuse($call, sprintf('docs/operational.md does not explain the code %s', $code->value));
        }
    }

    private function checkValue(Node $value): void
    {
        if ($this->isUnsafe($value)) {
            $this->refuse($value, 'log the exception or an id, not a text that can hold personal data');
        }
    }

    /**
     * @param bool $assigned the result of a method is judged by the method alone, not by its arguments
     */
    private function isUnsafe(Node $value, bool $assigned = false): bool
    {
        $own = match (true) {
            $value instanceof Node\Expr\MethodCall, $value instanceof Node\Expr\NullsafeMethodCall
                => $value->name instanceof Node\Identifier && in_array($value->name->toLowerString(), self::FORBIDDEN_METHODS, true),
            $value instanceof Node\Expr\PropertyFetch, $value instanceof Node\Expr\NullsafePropertyFetch
                => ! $value->name instanceof Node\Identifier || $this->isPersonal($value->name->toString()),
            $value instanceof Node\Expr\Variable
                => ! is_string($value->name) || isset($this->unsafe[$value->name]) || $this->isPersonal($value->name),
            $value instanceof Node\Expr\FuncCall => in_array($this->functionName($value), self::DUMPS, true),
            // Both call __toString, which for an exception is its text and its trace.
            $value instanceof Node\Expr\Cast\String_ => ! $value->expr instanceof Node\Expr\MethodCall
                || ! $value->expr->name instanceof Node\Identifier || $value->expr->name->toLowerString() === 'getprevious',
            default => $value instanceof Node\Scalar\InterpolatedString,
        };
        if ($own) {
            return true;
        }
        foreach ($value->getSubNodeNames() as $part) {
            if ($assigned && $part === 'args' && ! $value instanceof Node\Expr\FuncCall) {
                continue;
            }
            foreach (is_array($value->$part) ? $value->$part : [$value->$part] as $child) {
                if ($child instanceof Node && $this->isUnsafe($child, $assigned)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function isPersonal(string $name): bool
    {
        return preg_match(self::FORBIDDEN_NAME, $this->snake($name)) === 1;
    }

    private function snake(string $name): string
    {
        return strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $name));
    }

    private function isLogger(Node\Expr $expression): bool
    {
        $name = match (true) {
            $expression instanceof Node\Expr\Variable => $expression->name,
            $expression instanceof Node\Expr\PropertyFetch, $expression instanceof Node\Expr\NullsafePropertyFetch,
            $expression instanceof Node\Expr\StaticPropertyFetch, $expression instanceof Node\Expr\MethodCall,
            $expression instanceof Node\Expr\NullsafeMethodCall, $expression instanceof Node\Expr\StaticCall => $expression->name,
            default => '',
        };
        $name = $name instanceof Node\Identifier || $name instanceof Node\VarLikeIdentifier ? $name->toString() : $name;

        return is_string($name) && str_ends_with(strtolower($name), 'logger');
    }

    private function functionName(Node\Expr\FuncCall $call): string
    {
        return $call->name instanceof Node\Name ? strtolower($call->name->getLast()) : '';
    }

    private function refuse(Node $node, string $reason): void
    {
        $this->violations[] = sprintf('%s:%d: %s', $this->path, $node->getStartLine(), $reason);
    }
}

$root = dirname(__DIR__);
// The test of this script gives a directory of its own.
$sources = $argv[1] ?? $root . '/src';
$runbook = (string) file_get_contents($root . '/docs/operational.md');
$parser = (new ParserFactory())->createForHostVersion();
$violations = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sources, FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $path = basename($sources) . substr($file->getPathname(), strlen($sources));
    $rules = new LoggingRules($path, $runbook);
    $source = (string) file_get_contents($file->getPathname());
    // The type is what makes a logger, so a logger under another name is refused.
    if (preg_match_all('/\bLoggerInterface\b[\w\\\\|&?\s]*\s\$(\w+)/', $source, $names) > 0) {
        foreach ($names[1] as $name) {
            if (! str_ends_with(strtolower($name), 'logger')) {
                $violations[] = sprintf('%s: the logger $%s needs a name that ends in "logger"', $path, $name);
            }
        }
    }
    try {
        $traverser = new NodeTraverser();
        $traverser->addVisitor($rules);
        $traverser->traverse($parser->parse($source) ?? []);
    } catch (PhpParser\Error $error) {
        $violations[] = sprintf('%s: %s', $path, $error->getMessage());
    }
    array_push($violations, ...$rules->violations());
}
sort($violations);
foreach ($violations as $violation) {
    echo 'UnsafeLogging: ' . $violation . PHP_EOL;
}
exit($violations === [] ? 0 : 1);
