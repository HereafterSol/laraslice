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
    json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n"
);

if (class_exists(\Symfony\Component\Yaml\Yaml::class)) {
    file_put_contents($dir.'/slice.yaml', \Symfony\Component\Yaml\Yaml::dump($manifest, 6, 2));
} else {
    // Fallback: minimal YAML emitter for this manifest's shape
    // (scalars, lists, nested maps) when symfony/yaml is absent.
    $emit = function ($value, int $indent) use (&$emit): string {
        $pad = str_repeat(' ', $indent);
        if (! is_array($value)) {
            return $pad.var_export($value, true)."\n";
        }
        $out = '';
        $isList = array_is_list($value);
        foreach ($value as $k => $v) {
            if (is_array($v)) {
                $out .= $isList ? $pad."-\n".$emit($v, $indent + 2) : $pad.$k.":\n".$emit($v, $indent + 2);
            } else {
                $out .= $isList ? $pad.'- '.var_export($v, true)."\n" : $pad.$k.': '.var_export($v, true)."\n";
            }
        }

        return $out;
    };
    file_put_contents($dir.'/slice.yaml', $emit($manifest, 0));
}

echo "wrote slice.json and slice.yaml from manifest.source.php\n";
