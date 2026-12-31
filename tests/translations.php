<?php

// Checks the language files in lang/: every file is valid JSON, has a translation for
// every text the interface marks with __(), keeps the :placeholders, and plural texts
// have the number of forms the language needs. Run: php tests/translations.php

$root = dirname(__DIR__);
$fail = 0;
$check = function (bool $ok, string $what) use (&$fail) {
    if (! $ok) {
        $fail++;
        echo "FAIL $what\n";
    }
};

require $root.'/app/Support/Locales.php';
require $root.'/app/Support/Reactions.php';
$langs = array_keys(App\Support\Locales::ALL);

// Texts marked for translation in the code.
$keys = [];
$dirs = ['app', 'resources/views', 'public/install', 'public/js'];
$pattern = '/(?<![A-Za-z0-9_>$])(?:__|trans_choice|t|T)\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1/';
foreach ($dirs as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (! preg_match('/\.(php|js)$/', $file->getFilename())) {
            continue;
        }
        preg_match_all($pattern, file_get_contents($file->getPathname()), $m, PREG_SET_ORDER);
        foreach ($m as [, $quote, $text]) {
            if ($quote === '"' && str_contains($text, '$')) {
                continue;
            }
            $keys[str_replace('\\'.$quote, $quote, $text)] = true;
        }
    }
}
foreach (App\Support\Locales::JS_STRINGS as $text) {
    $keys[$text] = true;
}
foreach (App\Support\Reactions::ALL as [, $label]) {
    $keys[$label] = true;
}
preg_match('/const SIDEBAR = \[(.*?)\];/s', file_get_contents($root.'/app/Models/Setting.php'), $m);
preg_match_all("/=> '([^']+)'/", $m[1] ?? '', $m);
$check(count($m[1]) >= 10, 'found the sidebar section names');
foreach ($m[1] as $label) {
    $keys[$label] = true;
}
preg_match('/const STARTERS = \[(.*?)\n    \];/s', file_get_contents($root.'/app/Models/Page.php'), $m);
preg_match_all("/=> \['([^']+)'/", $m[1] ?? '', $m);
$check(count($m[1]) >= 6, 'found the starter page titles');
foreach ($m[1] as $label) {
    $keys[$label] = true;
}
$check(count($keys) > 400, 'found the texts marked for translation ('.count($keys).')');

$forms = ['zh' => 1, 'id' => 1, 'ru' => 3, 'ar' => 6];
$placeholders = function (string $s): array {
    preg_match_all('/:[a-z_]+/', $s, $m);
    $m = array_unique($m[0]);
    sort($m);

    return $m;
};

foreach ($langs as $code) {
    if ($code === 'en') {
        continue;
    }
    $file = "$root/lang/$code.json";
    $data = is_file($file) ? json_decode(file_get_contents($file), true) : null;
    $check(is_array($data), "lang/$code.json is valid JSON");
    if (! is_array($data)) {
        continue;
    }
    $check(is_file("$root/lang/$code/validation.php"), "lang/$code/validation.php exists");
    foreach (array_keys($keys) as $key) {
        if (! isset($data[$key])) {
            $check(false, "$code: missing translation for \"$key\"");
            continue;
        }
        $value = $data[$key];
        if (str_contains($key, '|')) {
            $parts = explode('|', $value);
            $check(count($parts) === ($forms[$code] ?? 2), "$code: \"$key\" has the right number of plural forms");
            foreach ($parts as $part) {
                $check(array_diff($placeholders($part), $placeholders($key)) === [], "$code: \"$key\" uses only known placeholders");
            }
        } else {
            $check($placeholders($value) === $placeholders($key), "$code: \"$key\" keeps its placeholders");
        }
    }
}

echo $fail ? "$fail problem(s)\n" : 'Translations: all '.(count($langs) - 1).' languages complete ('.count($keys)." texts each)\n";
exit($fail ? 1 : 0);
