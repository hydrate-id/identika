<?php

declare(strict_types = 1);

/*
 * Builds src/RegionData.php from a git clone of laravolt/indonesia.
 *
 *   php scripts/build-regions.php --laravolt=/path/to/indonesia [--tag=v0.46] [--check]
 *       [--summary=file.md] [--changelog=file.md]
 *
 * The current regions come from the newest tag (or --tag). Every code that any Kemendagri-coded
 * tag ever had (district codes of six digits, v0.30 onwards) is kept as a retired code, because a
 * NIK never changes after its region is split or moved. Codes already in src/RegionData.php are
 * never dropped either, so the list only grows even if laravolt rewrites its history.
 *
 * --check rebuilds from the tag recorded in src/RegionData.php and fails when the result differs
 * from the committed file. The script never edits the file in that mode.
 *
 * --summary writes the pull request text (every new, retired and renamed region); --changelog
 * writes the one CHANGELOG line of the release.
 */

const REPOSITORY = 'https://github.com/laravolt/indonesia';
const TARGET = __DIR__ . '/../src/RegionData.php';
const KEYS = ['source' => 'SOURCE', 'provinces' => 'PROVINCES', 'cities' => 'CITIES', 'districts' => 'DISTRICTS', 'postal_codes' => 'POSTAL_CODES', 'retired' => 'RETIRED'];
const FILES = [
    'provinces' => 'resources/csv/provinces.csv',
    'cities' => 'resources/csv/cities.csv',
    'districts' => 'resources/csv/districts.csv',
];
const LENGTHS = ['provinces' => 2, 'cities' => 4, 'districts' => 6];

$options = getopt('', ['laravolt:', 'tag:', 'check', 'summary:', 'changelog:']);
$laravolt = $options['laravolt'] ?? null;

if (! is_string($laravolt) || ! is_dir($laravolt . '/.git')) {
    fail('Pass --laravolt=<path to a git clone of ' . REPOSITORY . '>.');
}

$check = isset($options['check']);
$previous = previous();
$tags = tags($laravolt);

if ($check) {
    $tag = $previous['source']['tag'] ?? fail('src/RegionData.php has no source tag to check against.');
} else {
    $tag = $options['tag'] ?? end($tags);
}

if (! in_array($tag, $tags, true)) {
    fail("laravolt has no tag $tag.");
}

$current = snapshot($laravolt, $tag, true);

if (null === $current) {
    fail("laravolt $tag does not hold Kemendagri codes.");
}

// Every older tag with Kemendagri codes feeds the retired list; the BPS-coded ones before v0.30 do not.
$history = [];

foreach ($tags as $old) {
    if ($old === $tag) {
        break;
    }

    $snapshot = snapshot($laravolt, $old, false);

    if (null !== $snapshot) {
        $history[$old] = $snapshot;
    }
}

$retired = [];

foreach ($history as $old => $snapshot) {
    foreach ($snapshot as $level => $rows) {
        foreach ($rows as $code => $name) {
            if (! isset($current[$level][$code])) {
                $retired[$code] = ['name' => $name, 'until' => $old];
            }
        }
    }
}

// Never drop a code an earlier build knew.
foreach (['provinces', 'cities', 'districts'] as $level) {
    foreach ($previous[$level] ?? [] as $code => $name) {
        if (! isset($current[$level][$code]) && ! isset($retired[$code])) {
            $retired[$code] = ['name' => $name, 'until' => $previous['source']['tag']];
        }
    }
}

foreach ($previous['retired'] ?? [] as $code => [$name, $until]) {
    if (! isset($current[level((string) $code)][$code]) && ! isset($retired[$code])) {
        $retired[$code] = ['name' => $name, 'until' => $until];
    }
}

ksort($retired, SORT_STRING);

$data = [
    'source' => [
        'repository' => REPOSITORY,
        'tag' => $tag,
        'commit' => git($laravolt, ['rev-list', '-n', '1', $tag]),
        'history' => array_keys($history),
    ],
    'provinces' => $current['provinces'],
    'cities' => $current['cities'],
    'districts' => $current['districts'],
    'postal_codes' => postalCodes($laravolt, $tag, $current['districts']),
    'retired' => [],
];

foreach ($retired as $code => $row) {
    $data['retired'][(string) $code] = [$row['name'], $row['until'], successor((string) $code, $row['name'], $data, $retired)];
}

$php = render($data);

if ($check) {
    if (! is_file(TARGET) || file_get_contents(TARGET) !== $php) {
        fail("src/RegionData.php does not match laravolt $tag. Run scripts/build-regions.php --laravolt=<clone> --tag=$tag.");
    }

    fwrite(STDOUT, "src/RegionData.php matches laravolt $tag.\n");
    exit(0);
}

file_put_contents(TARGET, $php);

$summary = summary($previous, $data);
fwrite(STDOUT, $summary);

if (isset($options['summary'])) {
    file_put_contents($options['summary'], $summary);
}

if (isset($options['changelog'])) {
    file_put_contents($options['changelog'], changelog($previous, $data) . "\n");
}

/**
 * The laravolt tags, oldest first.
 *
 * @return list<string>
 */
function tags(string $laravolt): array
{
    $tags = array_values(array_filter(explode("\n", git($laravolt, ['tag', '--list', 'v*', '--sort=v:refname']))));

    return [] === $tags ? fail('laravolt has no tags; clone it with its tags.') : $tags;
}

/**
 * The regions of one tag, or null when it is not Kemendagri-coded. With $strict, a malformed file
 * stops the build instead of skipping the tag, since a change in laravolt's layout must be seen.
 *
 * @return array{provinces: array<string, string>, cities: array<string, string>, districts: array<string, string>}|null
 */
function snapshot(string $laravolt, string $tag, bool $strict): ?array
{
    $snapshot = [];

    foreach (FILES as $level => $path) {
        $rows = [];
        $content = git($laravolt, ['show', "$tag:$path"], ! $strict);

        if (null === $content) {
            return null;
        }

        foreach (explode("\n", trim($content)) as $line => $raw) {
            $columns = str_getcsv($raw, ',', '"', '');
            $code = trim((string) ($columns[0] ?? ''));
            $nameColumn = 'provinces' === $level ? 1 : 2;
            $name = trim((string) ($columns[$nameColumn] ?? ''));

            $valid = ctype_digit($code) && strlen($code) === LENGTHS[$level] && '' !== $name;

            if ($valid && 'provinces' !== $level) {
                $parent = trim((string) ($columns[1] ?? ''));
                $valid = substr($code, 0, LENGTHS[$level] - 2) === $parent;
            }

            if (! $valid) {
                if ($strict) {
                    fail(sprintf('laravolt %s %s line %d is not "code,parent,name": %s', $tag, $path, $line + 1, $raw));
                }

                return null;
            }

            $rows[$code] = preg_replace('/\s+/', ' ', $name);
        }

        $snapshot[$level] = $rows;
    }

    foreach (['cities' => 'provinces', 'districts' => 'cities'] as $level => $parentLevel) {
        foreach (array_keys($snapshot[$level]) as $code) {
            if (! isset($snapshot[$parentLevel][substr((string) $code, 0, LENGTHS[$parentLevel])])) {
                if ($strict) {
                    fail("laravolt $tag: $level code $code has no parent in $parentLevel.");
                }

                return null;
            }
        }
    }

    if ($strict && (count($snapshot['provinces']) < 30 || count($snapshot['cities']) < 500 || count($snapshot['districts']) < 7000)) {
        fail("laravolt $tag holds too few regions; its layout may have changed.");
    }

    return $snapshot;
}

/**
 * The postal codes of each district, from the villages of that tag.
 *
 * @param array<string, string> $districts
 *
 * @return array<string, list<string>>
 */
function postalCodes(string $laravolt, string $tag, array $districts): array
{
    $postal = [];
    $files = array_filter(explode("\n", git($laravolt, ['ls-tree', '--name-only', "$tag:resources/csv/villages"], true) ?? ''));

    foreach ($files as $file) {
        $content = git($laravolt, ['show', "$tag:resources/csv/villages/$file"]);

        foreach (explode("\n", trim($content)) as $raw) {
            $columns = str_getcsv($raw, ',', '"', '');
            $district = trim((string) ($columns[1] ?? ''));
            $code = trim((string) ($columns[5] ?? ''));

            if (isset($districts[$district]) && 1 === preg_match('/^\d{5}$/', $code)) {
                $postal[$district][$code] = true;
            }
        }
    }

    ksort($postal, SORT_STRING);

    return array_map(static function (array $codes): array {
        $codes = array_map('strval', array_keys($codes));
        sort($codes, SORT_STRING);

        return $codes;
    }, $postal);
}

/**
 * The current code that took over a retired one: the same name under the same parent, or under
 * the code that took over its parent. Null when there is no single match.
 *
 * @param array<string, mixed> $data
 * @param array<string, array{name: string, until: string}> $retired
 */
function successor(string $code, string $name, array $data, array $retired): ?string
{
    $level = level($code);

    if ('provinces' === $level) {
        return null;
    }

    $parentLength = LENGTHS[$level] - 2;
    $parent = substr($code, 0, $parentLength);
    $parents = [$parent];

    if (isset($retired[$parent])) {
        $parentSuccessor = successor($parent, $retired[$parent]['name'], $data, $retired);

        if (null !== $parentSuccessor) {
            $parents[] = $parentSuccessor;
        }
    }

    $matches = [];

    foreach ($data[$level] as $candidate => $candidateName) {
        if ($candidateName === $name && in_array(substr((string) $candidate, 0, $parentLength), $parents, true)) {
            $matches[] = (string) $candidate;
        }
    }

    if (1 === count($matches)) {
        return $matches[0];
    }

    if ('cities' !== $level) {
        return null;
    }

    // A city moved to a new province keeps its name; look for it anywhere.
    $matches = array_keys(array_filter($data['cities'], static fn (string $candidateName): bool => $candidateName === $name));

    return 1 === count($matches) ? (string) $matches[0] : null;
}

function level(string $code): string
{
    return match (strlen($code)) {
        2 => 'provinces',
        4 => 'cities',
        6 => 'districts',
        default => fail("Unexpected region code $code."),
    };
}

/**
 * The data of the committed src/RegionData.php, or null before the first build.
 *
 * @return array<string, mixed>|null
 */
function previous(): ?array
{
    if (! is_file(TARGET)) {
        return null;
    }

    require_once TARGET;

    $data = [];

    foreach (KEYS as $key => $constant) {
        $data[$key] = constant('HydrateId\\Identika\\RegionData::' . $constant);
    }

    return $data;
}

/**
 * @param array<string, mixed> $data
 */
function render(array $data): string
{
    $types = [
        'SOURCE' => 'array{repository: string, tag: string, commit: string, history: list<string>}',
        'PROVINCES' => 'array<int|string, string>',
        'CITIES' => 'array<int|string, string>',
        'DISTRICTS' => 'array<int|string, string>',
        'POSTAL_CODES' => 'array<int|string, list<string>>',
        'RETIRED' => 'array<int|string, array{0: string, 1: string, 2: string|null}>',
    ];
    $out = "<?php\n\ndeclare(strict_types = 1);\n\nnamespace HydrateId\\Identika;\n\n"
        . "/**\n * Generated by scripts/build-regions.php from laravolt/indonesia. Do not edit by hand.\n *\n * @internal\n */\n"
        . "final class RegionData\n{\n";
    $first = true;

    foreach (KEYS as $key => $constant) {
        $out .= ($first ? '' : "\n") . "    /**\n     * @var {$types[$constant]}\n     */\n"
            . "    public const $constant = " . export($data[$key], 1) . ";\n";
        $first = false;
    }

    return $out . "}\n";
}

function export(mixed $value, int $depth): string
{
    if (! is_array($value)) {
        return null === $value ? 'null' : var_export($value, true);
    }

    if ([] === $value) {
        return '[]';
    }

    $list = array_is_list($value);
    $scalars = array_filter($value, static fn (mixed $item): bool => ! is_array($item));

    // Short rows (a retired entry, a list of postal codes) stay on one line.
    if (count($scalars) === count($value) && $list) {
        return '[' . implode(', ', array_map(static fn (mixed $item): string => export($item, 0), $value)) . ']';
    }

    $indent = str_repeat('    ', $depth + 1);
    $out = "[\n";

    foreach ($value as $key => $item) {
        $out .= $indent . ($list ? '' : var_export((string) $key, true) . ' => ') . export($item, $depth + 1) . ",\n";
    }

    return $out . str_repeat('    ', $depth) . ']';
}

/**
 * @param array<string, mixed>|null $previous
 * @param array<string, mixed> $data
 */
function summary(?array $previous, array $data): string
{
    $out = sprintf("## laravolt/indonesia %s\n\n", $data['source']['tag']);
    $out .= sprintf(
        "Source: %s/tree/%s (`%s`).\n\n",
        REPOSITORY,
        $data['source']['tag'],
        substr($data['source']['commit'], 0, 12),
    );
    $out .= sprintf(
        "| | Now | Before |\n|---|---|---|\n| Provinces | %d | %s |\n| Cities | %d | %s |\n| Districts | %d | %s |\n| Retired codes | %d | %s |\n\n",
        count($data['provinces']),
        null === $previous ? '-' : count($previous['provinces']),
        count($data['cities']),
        null === $previous ? '-' : count($previous['cities']),
        count($data['districts']),
        null === $previous ? '-' : count($previous['districts']),
        count($data['retired']),
        null === $previous ? '-' : count($previous['retired']),
    );

    if (null === $previous) {
        return $out;
    }

    foreach (['provinces', 'cities', 'districts'] as $level) {
        $added = array_diff_key($data[$level], $previous[$level]);
        $removed = array_diff_key($previous[$level], $data[$level]);
        $renamed = array_filter(
            array_intersect_key($data[$level], $previous[$level]),
            static fn (string $name, int | string $code): bool => $previous[$level][$code] !== $name,
            ARRAY_FILTER_USE_BOTH,
        );

        foreach (['New' => $added, 'Retired (kept valid)' => $removed] as $label => $rows) {
            if ([] !== $rows) {
                $out .= "### $label $level\n\n";

                foreach ($rows as $code => $name) {
                    $out .= "- `$code` $name\n";
                }

                $out .= "\n";
            }
        }

        if ([] !== $renamed) {
            $out .= "### Renamed $level\n\n";

            foreach ($renamed as $code => $name) {
                $out .= "- `$code` {$previous[$level][$code]} → $name\n";
            }

            $out .= "\n";
        }
    }

    return $out;
}

/**
 * One CHANGELOG line: the laravolt release and how many regions it added, retired and renamed.
 *
 * @param array<string, mixed>|null $previous
 * @param array<string, mixed> $data
 */
function changelog(?array $previous, array $data): string
{
    $added = $retired = $renamed = 0;

    foreach (['provinces', 'cities', 'districts'] as $level) {
        $before = $previous[$level] ?? [];
        $added += count(array_diff_key($data[$level], $before));
        $retired += count(array_diff_key($before, $data[$level]));

        foreach (array_intersect_key($data[$level], $before) as $code => $name) {
            $renamed += $before[$code] !== $name ? 1 : 0;
        }
    }

    $postal = $data['postal_codes'] !== ($previous['postal_codes'] ?? []) ? ', postal codes updated' : '';

    return sprintf(
        '- Region data from [laravolt/indonesia %1$s](%2$s/releases/tag/%1$s): %3$d new, %4$d retired (still valid), %5$d renamed%6$s.',
        $data['source']['tag'],
        REPOSITORY,
        $added,
        $retired,
        $renamed,
        $postal,
    );
}

/**
 * @param list<string> $arguments
 */
function git(string $repository, array $arguments, bool $optional = false): ?string
{
    $process = proc_open(
        array_merge(['git', '-C', $repository], $arguments),
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );

    if (! is_resource($process)) {
        fail('Could not run git.');
    }

    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    if (0 !== proc_close($process)) {
        if ($optional) {
            return null;
        }

        fail('git ' . implode(' ', $arguments) . ' failed: ' . trim((string) $error));
    }

    return trim((string) $output);
}

function fail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}
