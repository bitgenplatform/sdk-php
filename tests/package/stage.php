<?php

declare(strict_types=1);

/**
 * Builds the archive an integrator receives — what `composer require` installs — into the directory given, by
 * copying the repository without the paths `.gitattributes` marks `export-ignore`. No git is involved, so the
 * staged copy is what Packagist would serve from the working tree.
 *
 * Usage: php tests/package/stage.php /tmp/package
 */
$root = dirname(__DIR__, 2);
$target = $argv[1] ?? '';
if ($target === '') {
    fwrite(STDERR, "usage: php tests/package/stage.php <target>\n");
    exit(1);
}

$excluded = [];
foreach (file($root . '/.gitattributes', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    if (str_starts_with(trim($line), '#') || !str_contains($line, 'export-ignore')) {
        continue;
    }
    $excluded[] = trim(explode(' ', trim($line))[0], '/');
}
if ($excluded === []) {
    fwrite(STDERR, ".gitattributes carries no export-ignore: the archive would hold the whole repository\n");
    exit(1);
}

// what git never tracks is not in the archive either
foreach (file($root . '/.gitignore', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    $line = trim($line);
    if ($line !== '' && !str_starts_with($line, '#')) {
        $excluded[] = trim($line, '/');
    }
}
$excluded[] = '.git';
$excluded[] = '.idea';

// a pattern matches the path itself and everything under it, at any depth (`/src/Resource`, `/tests`)
$skip = static function (string $relative) use ($excluded): bool {
    foreach ($excluded as $pattern) {
        if ($relative === $pattern || str_starts_with($relative, $pattern . '/')) {
            return true;
        }
    }

    return false;
};

$copied = 0;
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
/** @var SplFileInfo $file */
foreach ($iterator as $file) {
    $relative = substr($file->getPathname(), strlen($root) + 1);
    if ($relative === '' || $skip($relative)) {
        continue;
    }
    $destination = $target . '/' . $relative;
    if ($file->isDir()) {
        if (!is_dir($destination) && !mkdir($destination, 0o777, true)) {
            fwrite(STDERR, "cannot create {$destination}\n");
            exit(1);
        }
        continue;
    }
    if (!is_dir(dirname($destination))) {
        mkdir(dirname($destination), 0o777, true);
    }
    if (!copy($file->getPathname(), $destination)) {
        fwrite(STDERR, "cannot copy {$relative}\n");
        exit(1);
    }
    $copied++;
}

printf("staged %d files into %s (without %s)%s", $copied, $target, implode(', ', $excluded), PHP_EOL);
