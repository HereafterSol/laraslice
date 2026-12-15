<?php

/**
 * Regenerate slice.yaml + slice.json from manifest.source.php.
 * Usage: php src/Slices/Notifications/generate-manifests.php
 * Run from anywhere; paths resolve relative to this file.
 */

$dir = __DIR__;
$manifest = require $dir.'/manifest.source.php';

file_put_contents(
    $dir.'/slice.json',
    json_encode($manifest, JSON_UNESCAPED_SLASHES)."\n"
);

if (class_exists(\Symfony\Component\Yaml\Yaml::class)) {
    file_put_contents($dir.'/slice.yaml', \Symfony\Component\Yaml\Yaml::dump($manifest, 6, 2));
} else {
    // Fallback: minimal YAML emitter for this manifest's shape
    // (scalars, lists, nested maps) when symfony/yaml is absent.
    // YAML scalar escaping is NOT PHP var_export escaping: inside a
    // YAML single-quoted scalar a quote doubles ('') and a backslash
    // is literal, so var_export's \' and \\ corrupt values carrying
    // apostrophes or backslashes. Multiline/control strings use a
    // JSON double-quoted scalar (valid YAML flow scalar).
    $scalar = function ($v): string {
        if ($v === null) {
            return 'null';
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        $s = (string) $v;
        if (preg_match('/[\x00-\x1F\x7F]/', $s)) {
            return json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return "'".str_replace("'", "''", $s)."'";
    };
    $emit = function ($value, int $indent) use (&$emit, $scalar): string {
        $pad = str_repeat(' ', $indent);
        if (! is_array($value)) {
            return $pad.$scalar($value)."\n";
        }
        if ($value === []) {
            return $pad."[]\n";
        }
        $out = '';
        $isList = array_is_list($value);
        foreach ($value as $k => $v) {
            // Plain keys only when unambiguous: YAML 1.1 parsers read
            // y/n/yes/no/on/off/true/false/null as non-string keys.
            $key = is_int($k) ? (string) $k
                : (preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/', (string) $k)
                    && ! in_array(strtolower((string) $k),
                        ['y', 'n', 'yes', 'no', 'on', 'off', 'true',
                         'false', 'null', '~'], true)
                    ? (string) $k : $scalar((string) $k));
            if (is_array($v) && $v !== []) {
                $out .= $isList ? $pad."-\n".$emit($v, $indent + 2) : $pad.$key.":\n".$emit($v, $indent + 2);
            } elseif (is_array($v)) {
                $out .= $isList ? $pad."- []\n" : $pad.$key.": []\n";
            } else {
                $out .= $isList ? $pad.'- '.$scalar($v)."\n" : $pad.$key.': '.$scalar($v)."\n";
            }
        }

        return $out;
    };
    file_put_contents($dir.'/slice.yaml', $emit($manifest, 0));
}

echo "wrote slice.json and slice.yaml from manifest.source.php\n";
