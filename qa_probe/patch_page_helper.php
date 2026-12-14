<?php
/** patch_page_helper：把各插件散落的 page 解析统一替换为 $req->page()（黑C 修复，PM 批次1） */
$files = array_merge(
    glob(__DIR__ . '/../plugins/*/*.php'),
    glob(__DIR__ . '/../plugins/*/*/*.php'),
    glob(__DIR__ . '/../plugins/*/*/*/*.php')
);
$n = 0;
foreach ($files as $f) {
    $s = file_get_contents($f);
    $o = $s;
    $s = str_replace("max(1, (int)\$req->query('page', 1))", '$req->page()', $s);
    $s = str_replace("max(1, (int)\$req->query('p', 1))", '$req->page()', $s);
    if ($s !== $o) {
        file_put_contents($f, $s);
        $n++;
        echo $f, PHP_EOL;
    }
}
echo 'patched=', $n, PHP_EOL;
