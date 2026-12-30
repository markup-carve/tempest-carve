<?php

declare(strict_types=1);

namespace MarkupCarve\Tempest\Console;

use FilesystemIterator;
use InvalidArgumentException;
use MarkupCarve\Carve\Diagnostics\Channel;
use MarkupCarve\Carve\Diagnostics\Diagnostic;
use MarkupCarve\Carve\Diagnostics\Fidelity;
use MarkupCarve\Carve\Import\ImportResult;
use MarkupCarve\Carve\Include\FileResolver;
use MarkupCarve\Carve\Option\ImportFormat;
use MarkupCarve\Tempest\CarveRenderer;
use MarkupCarve\Tempest\Internal\DiagnosticPositions;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tempest\Console\Console;
use Tempest\Console\ConsoleArgument;
use Tempest\Console\ConsoleCommand;
use Tempest\Console\ExitCode;
use Throwable;

final readonly class CarveCommands
{
    public function __construct(
        private Console $console,
        private CarveRenderer $carve,
    ) {
    }

    #[ConsoleCommand(name: 'carve:render', description: 'Render a Carve file as HTML, plain text, Markdown or ANSI')]
    public function render(
        #[ConsoleArgument(description: 'The .crv file to render')]
        string $path,
        #[ConsoleArgument(description: 'html, text, markdown or ansi')]
        string $format = 'html',
        #[ConsoleArgument(description: 'A named renderer from CarveConfig::$namedRenderers')]
        ?string $renderer = null,
        #[ConsoleArgument(description: 'Write to this file instead of the console')]
        ?string $output = null,
    ): ExitCode {
        $source = $this->read($path);
        if ($source === null) {
            return ExitCode::ERROR;
        }

        try {
            $carve = $renderer === null || $renderer === '' ? $this->carve : $this->carve->named($renderer);
            $rendered = match ($format) {
                'html' => $carve->renderHtml($source),
                'text', 'plain' => $carve->renderPlainText($source),
                'markdown', 'md' => $carve->renderMarkdown($source),
                'ansi' => $carve->renderAnsi($source),
                default => throw new InvalidArgumentException(sprintf('Unknown format [%s]. Use html, text, markdown or ansi.', $format)),
            };
        } catch (Throwable $exception) {
            $this->console->error($exception->getMessage());

            return ExitCode::ERROR;
        }

        return $this->emit($rendered, $output);
    }

    #[ConsoleCommand(name: 'carve:lint', description: 'Report Carve constructs that probably do not mean what the author intended')]
    public function lint(
        #[ConsoleArgument(description: 'A file, or a directory searched for *.crv')]
        string $path,
        #[ConsoleArgument(description: 'Also lint the files that include directives pull in from below this root')]
        ?string $includeRoot = null,
    ): ExitCode {
        if ($includeRoot === null || $includeRoot === '') {
            return $this->lintFiles([$path], null);
        }
        $resolved = realpath($includeRoot);
        if ($resolved === false || !is_dir($resolved)) {
            $this->console->error(sprintf('Include root [%s] is not a directory.', $includeRoot));

            return ExitCode::ERROR;
        }

        return $this->lintFiles([$path], $resolved);
    }

    #[ConsoleCommand(name: 'carve:fmt', description: 'Print Carve files in canonical form, or rewrite or check them')]
    public function fmt(
        #[ConsoleArgument(description: 'A file, or a directory searched for *.crv')]
        string $path,
        #[ConsoleArgument(description: 'Rewrite each file in place')]
        bool $write = false,
        #[ConsoleArgument(description: 'Fail if a file is not formatted, without changing it')]
        bool $check = false,
        #[ConsoleArgument(description: 'Pad pipe table cells so the columns line up')]
        bool $alignTables = false,
    ): ExitCode {
        if ($write && $check) {
            $this->console->error('--write and --check are mutually exclusive.');

            return ExitCode::INVALID;
        }

        $failed = false;
        $unformatted = 0;
        foreach ($this->files([$path], $failed) as $file) {
            $source = $this->read($file);
            if ($source === null) {
                $failed = true;

                continue;
            }
            try {
                $formatted = $this->carve->format($source, $alignTables);
            } catch (Throwable $exception) {
                $failed = true;
                $this->console->error(sprintf('File [%s] could not be formatted: %s', $file, $exception->getMessage()));

                continue;
            }
            if ($check) {
                if ($formatted !== $source) {
                    $unformatted++;
                    $this->console->writeln(sprintf('%s is not formatted', $file));
                }

                continue;
            }
            if ($write) {
                if ($formatted !== $source && @file_put_contents($file, $formatted) === false) {
                    $failed = true;
                    $this->console->error(sprintf('File [%s] could not be written.', $file));
                }

                continue;
            }
            $this->console->writeRaw($formatted);
        }

        if ($unformatted > 0) {
            $this->console->error(sprintf('%d file(s) not formatted.', $unformatted));

            return ExitCode::ERROR;
        }

        return $failed ? ExitCode::ERROR : ExitCode::SUCCESS;
    }

    #[ConsoleCommand(name: 'carve:convert', description: 'Convert a Markdown or HTML file into Carve')]
    public function convert(
        #[ConsoleArgument(description: 'The Markdown or HTML file to convert')]
        string $path,
        #[ConsoleArgument(description: 'markdown (GitHub Flavored), gfm or html (guessed from the file extension)')]
        ?string $from = null,
        #[ConsoleArgument(description: 'Write to this file instead of the console')]
        ?string $output = null,
    ): ExitCode {
        $source = $this->read($path);
        if ($source === null) {
            return ExitCode::ERROR;
        }

        $from = $from !== null && $from !== '' ? strtolower($from) : match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'md', 'markdown' => 'markdown',
            'html', 'htm' => 'html',
            default => null,
        };
        try {
            $converted = match ($from) {
                'markdown', 'md', 'gfm' => $this->carve->import($source, ImportFormat::Gfm),
                'html' => $this->carve->import($source, ImportFormat::Html),
                default => null,
            };
        } catch (Throwable $exception) {
            $this->console->error($exception->getMessage());

            return ExitCode::ERROR;
        }
        if ($converted === null) {
            $this->console->error('Cannot tell the input format. Pass --from=markdown or --from=html.');

            return ExitCode::INVALID;
        }

        $this->reportLosses($path, $source, $converted);

        return $this->emit($converted->source, $output);
    }

    /**
     * Standard error, so that redirected output holds only the converted document.
     */
    private function reportLosses(string $path, string $source, ImportResult $result): void
    {
        $positions = new DiagnosticPositions($source);
        foreach ($result->diagnostics as $diagnostic) {
            // A Markdown import also assesses every node it read; only what it dropped is a loss.
            if ($diagnostic->channel !== Channel::RenderLoss && $diagnostic->fidelity !== Fidelity::Dropped) {
                continue;
            }
            fwrite(STDERR, sprintf("%s  %s  %s\n", $path . $this->location($diagnostic, $positions), $diagnostic->code->value, self::printable($diagnostic->message)));
        }
        if ($result->suppressedDiagnostics > 0) {
            fwrite(STDERR, sprintf("%s: %d more not shown\n", $path, $result->suppressedDiagnostics));
        }
    }

    /**
     * As much of `:line:column` as the importer knows.
     */
    private function location(Diagnostic $diagnostic, DiagnosticPositions $positions): string
    {
        $line = $diagnostic->sourceLine;
        if ($diagnostic->range !== null) {
            [$found, $column] = $positions->of($diagnostic);
            // Markdown also ends a line at a lone carriage return; then only its own line number is right.
            if ($line === null || $line === $found) {
                return sprintf(':%d:%d', $found, $column);
            }
        }

        return $line === null ? '' : ':' . $line;
    }

    /**
     * @param array<string> $paths
     * @param string|null $includeRoot
     */
    private function lintFiles(array $paths, ?string $includeRoot): ExitCode
    {
        $missing = false;
        $rows = [];
        $resolver = $includeRoot === null ? null : FileResolver::forRoot($includeRoot);
        foreach ($this->files($paths, $missing) as $file) {
            $source = $this->read($file);
            if ($source === null) {
                $missing = true;

                continue;
            }
            $path = $resolver === null ? $file : ((string)realpath($file) ?: $file);
            $warnings = $resolver === null
                ? $this->carve->lint($source)
                : $this->carve->lintIncluded($source, $path, $resolver);
            foreach ($warnings as $warning) {
                $location = sprintf('%s:%d:%d', $warning->file ?? $path, $warning->line, $warning->column);
                // A file that is both linted and included by another one would report twice; the resolver names it from the root.
                $file = $warning->file === null ? $path : (realpath($includeRoot . '/' . $warning->file) ?: $warning->file);
                $key = implode("\0", [$file, $warning->line, $warning->column, $warning->rule, $warning->message]);
                if ($warning->file === null || !isset($rows[$key])) {
                    $rows[$key] = sprintf('%s  %s  %s', $location, $warning->rule, self::printable($warning->message));
                }
            }
        }

        if ($rows === []) {
            if (!$missing) {
                $this->console->success('No Carve problems found.');
            }

            return $missing ? ExitCode::ERROR : ExitCode::SUCCESS;
        }

        foreach ($rows as $row) {
            $this->console->writeRaw($row . PHP_EOL);
        }
        $this->console->error(sprintf('%d Carve problem(s) found.', count($rows)));

        return ExitCode::ERROR;
    }

    /**
     * @param array<string> $paths
     * @param bool $missing
     *
     * @return list<string>
     */
    private function files(array $paths, bool &$missing): array
    {
        $files = [];
        foreach ($paths as $path) {
            if (is_dir($path)) {
                $found = [];
                foreach ($this->entries($path) as $file) {
                    if ($file->isDir() && !$file->isReadable()) {
                        $missing = true;
                        $this->console->warning(sprintf('Skipping [%s]: not readable.', $file->getPathname()));

                        continue;
                    }
                    if ($file->isFile() && $file->getExtension() === 'crv') {
                        $found[] = $file->getPathname();
                    }
                }
                sort($found);
                array_push($files, ...$found);
            } elseif (is_file($path)) {
                $files[] = $path;
            } else {
                $missing = true;
                $this->console->warning(sprintf('Skipping [%s]: not found.', $path));
            }
        }

        return array_values(array_unique($files));
    }

    /**
     * The directory itself and everything below it, unreadable directories included.
     *
     * @return iterable<\SplFileInfo>
     */
    private function entries(string $directory): iterable
    {
        $root = new SplFileInfo($directory);

        yield $root;

        if (!$root->isReadable()) {
            return;
        }
        /** @var iterable<\SplFileInfo> $entries */
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
            RecursiveIteratorIterator::CATCH_GET_CHILD,
        );

        yield from $entries;
    }

    /**
     * A message can quote the document, whose control characters a terminal would obey.
     */
    private static function printable(string $message): string
    {
        return (string)preg_replace_callback(
            '/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]/',
            static fn (array $match): string => '\\x' . strtoupper(bin2hex($match[0])),
            $message,
        );
    }

    private function read(string $path): ?string
    {
        $source = is_file($path) && is_readable($path) ? @file_get_contents($path) : false;
        if ($source === false) {
            $this->console->error(sprintf('File [%s] is not readable.', $path));

            return null;
        }

        return $source;
    }

    private function emit(string $contents, ?string $output): ExitCode
    {
        if ($output === null || $output === '') {
            $this->console->writeRaw($contents);

            return ExitCode::SUCCESS;
        }
        if (@file_put_contents($output, $contents) === false) {
            $this->console->error(sprintf('Cannot write to [%s].', $output));

            return ExitCode::ERROR;
        }
        $this->console->success(sprintf('Written to [%s].', $output));

        return ExitCode::SUCCESS;
    }
}
