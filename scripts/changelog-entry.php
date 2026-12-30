<?php

declare(strict_types = 1);

/*
 * Adds a release entry under "## [Unreleased]" in CHANGELOG.md.
 *
 *   php scripts/changelog-entry.php --version=3.0.1 --line=changelog.md [--date=2027-01-04]
 *
 * --line is a file holding the entry's lines (scripts/build-regions.php --changelog writes one).
 * The entry goes under "### Changed". A version that is already in the changelog is an error, so a
 * rerun cannot add it twice.
 */

const CHANGELOG = __DIR__ . '/../CHANGELOG.md';
const ANCHOR = "## [Unreleased]\n";

$options = getopt('', ['version:', 'line:', 'date:']);
$version = $options['version'] ?? null;
$lineFile = $options['line'] ?? null;
$date = $options['date'] ?? gmdate('Y-m-d');

if (! is_string($version) || 1 !== preg_match('/^\d+\.\d+\.\d+$/', $version)) {
    fail('Pass --version=<major.minor.patch>, without the v.');
}

if (! is_string($lineFile) || ! is_file($lineFile)) {
    fail('Pass --line=<file with the entry lines>.');
}

$lines = trim((string) file_get_contents($lineFile));
$changelog = (string) file_get_contents(CHANGELOG);

if ('' === $lines) {
    fail("$lineFile is empty.");
}

if (! str_contains($changelog, ANCHOR)) {
    fail('CHANGELOG.md has no "## [Unreleased]" heading.');
}

if (str_contains($changelog, "## [$version]")) {
    fail("CHANGELOG.md already has $version.");
}

$entry = ANCHOR . "\n## [$version] - $date\n\n### Changed\n\n$lines\n";
file_put_contents(CHANGELOG, preg_replace('/' . preg_quote(ANCHOR, '/') . '\n?/', $entry . "\n", $changelog, 1));

function fail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}
