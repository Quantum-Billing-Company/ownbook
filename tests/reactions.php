<?php

// Checks App\Support\Reactions: the seven reactions and how counts are sorted.
// Run: php tests/reactions.php

require dirname(__DIR__).'/app/Support/Reactions.php';

use App\Support\Reactions;

$pass = 0;
$fail = 0;
$check = function (bool $ok, string $what) use (&$pass, &$fail) {
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'ok   ' : 'FAIL ').$what."\n";
};

$check(array_keys(Reactions::ALL) === ['like', 'love', 'care', 'haha', 'wow', 'sad', 'angry'], 'seven reactions in Facebook order, Like first');
$check(Reactions::valid('haha') && ! Reactions::valid('dislike') && ! Reactions::valid(null), 'only known reactions are valid');
$check(Reactions::sorted(['love' => 2, 'like' => 5, 'wow' => 0, 'bogus' => 9]) === ['like' => 5, 'love' => 2], 'counts sorted, empty and unknown dropped');
$check(array_keys(Reactions::sorted(['angry' => 1, 'love' => 1, 'like' => 1])) === ['like', 'love', 'angry'], 'ties keep the picker order');
$check(Reactions::sorted(null) === [], 'no counts');

echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
