<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit;

use FilesystemIterator;
use PhpToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

/**
 * Keeps the core free of frameworks, and keeps contracts and DTOs free of services.
 */
final class DependencyBoundaryTest extends TestCase
{
    private const SOURCE = __DIR__ . '/../../src';

    /** Namespaces each layer may use. Layers not listed may use the whole core. */
    private const ALLOWED = [
        'Contracts' => [
            'PHPWorkerGuard\\Contracts\\',
            'PHPWorkerGuard\\DTO\\',
            'PHPWorkerGuard\\Events\\',
            'PHPWorkerGuard\\Exceptions\\',
        ],
        'Events' => ['PHPWorkerGuard\\DTO\\', 'PHPWorkerGuard\\Events\\'],
        'DTO' => ['PHPWorkerGuard\\DTO\\', 'PHPWorkerGuard\\Exceptions\\'],
        'Exceptions' => ['PHPWorkerGuard\\DTO\\', 'PHPWorkerGuard\\Exceptions\\'],
    ];

    /** PHP extensions that are always present, so using their classes adds no dependency. */
    private const BUILT_IN = ['Core', 'SPL', 'date', 'json', 'random', 'standard'];

    #[DataProvider('sourceFiles')]
    public function testFileUsesOnlyWhatItsLayerAllows(string $path): void
    {
        $code = file_get_contents(self::SOURCE . '/' . $path);
        self::assertIsString($code);
        self::assertStringContainsString("\ndeclare(strict_types=1);\n", $code);

        $allowed = self::ALLOWED[explode('/', $path)[0]] ?? ['PHPWorkerGuard\\'];

        foreach (self::referencedNames($code) as $name) {
            self::assertTrue(
                self::isAllowed($name, $allowed),
                sprintf('%s must not depend on %s.', $path, $name),
            );
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function sourceFiles(): iterable
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(self::SOURCE, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen(self::SOURCE) + 1));

                yield $path => [$path];
            }
        }
    }

    /**
     * Returns imported and qualified class names, without the file's own namespace declaration.
     *
     * @return list<string>
     */
    private static function referencedNames(string $code): array
    {
        $names = [];
        $previous = null;

        foreach (PhpToken::tokenize($code) as $token) {
            if ($token->isIgnorable()) {
                continue;
            }

            $isQualified = $token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]);
            $isPlainImport = $token->is(T_STRING) && $previous?->is(T_USE) === true;

            if (($isQualified && $previous?->is(T_NAMESPACE) !== true) || $isPlainImport) {
                $names[] = ltrim($token->text, '\\');
            }

            $previous = $token;
        }

        return $names;
    }

    /**
     * @param list<string> $allowedNamespaces
     */
    private static function isAllowed(string $name, array $allowedNamespaces): bool
    {
        foreach ($allowedNamespaces as $namespace) {
            if (str_starts_with($name, $namespace)) {
                return true;
            }
        }

        return (class_exists($name) || interface_exists($name))
            && in_array((new ReflectionClass($name))->getExtensionName(), self::BUILT_IN, true);
    }
}
