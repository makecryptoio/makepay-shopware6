<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$failed = false;
$forbidden = [
    '/' . implode('', ['j', 'o', 'z', 'e', 'f']) . '/i',
    '/' . implode('', ['o', 'r', 'a', 'n', 'g', 'e', 'b', 't', 'c']) . '/i',
    '/' . implode('', ['v', 'c', 'p', '_']) . '[A-Za-z0-9]+/',
    '/' . implode('', ['s', 'b', 'p', '_']) . '[A-Za-z0-9]+/',
    '/' . implode('', ['P', 'a', 'y', 'm', 'e', 'n', 't', 's', '2', '0', '2', '5']) . '/',
];

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $file) {
    if (!$file instanceof SplFileInfo || !$file->isFile()) {
        continue;
    }

    $relativePath = str_replace($root . DIRECTORY_SEPARATOR, '', $file->getPathname());

    if (str_starts_with($relativePath, 'vendor' . DIRECTORY_SEPARATOR) || str_starts_with($relativePath, '.git' . DIRECTORY_SEPARATOR)) {
        continue;
    }

    $contents = (string) file_get_contents($file->getPathname());
    foreach ($forbidden as $pattern) {
        if (preg_match($pattern, $contents) === 1) {
            fwrite(STDERR, $relativePath . " contains forbidden or sensitive text.\n");
            $failed = true;
        }
    }

    if ($file->getExtension() === 'php') {
        $command = sprintf('php -l %s', escapeshellarg($file->getPathname()));
        exec($command, $output, $exitCode);
        if ($exitCode !== 0) {
            fwrite(STDERR, implode("\n", $output) . "\n");
            $failed = true;
        }
    }

    if ($file->getExtension() === 'xml') {
        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = false;
        if (@$dom->load($file->getPathname()) === false) {
            fwrite(STDERR, $relativePath . " is not valid XML.\n");
            $failed = true;
        }
    }
}

if ($failed) {
    exit(1);
}

echo "Shopware plugin files are valid.\n";
