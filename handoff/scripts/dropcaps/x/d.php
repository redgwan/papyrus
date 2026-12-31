<?php
require $argv[1].'/vendor/autoload.php';
$md = file_get_contents($argv[1].'/docs/css-support.md');
$md = substr($md, strpos($md, '## First letters'), 3000);
preg_match('/```css\n(.*?)```/s', $md, $css); preg_match('/```html\n(.*?)```/s', $md, $html);
$r = Papyrus\Papyrus::html('<style>@page{size:A5} body{line-height:1.75}'.$css[1].'</style><p class="chapter-start">Morning came slowly to the harbour town, and the boats that had waited all night for the tide began to stir on their ropes. A baker opened her shutters; two gulls argued over something that neither wanted.</p>'.str_replace('</p>', ' মাঝি গুনগুন করে গান গাইছিল আর তার ছেলে জাল গুছিয়ে রাখছিল। দূরে আজান শোনা যাচ্ছিল, আর নদীর ওপারে ধানখেতের উপর দিয়ে হালকা হাওয়া বয়ে যাচ্ছিল।</p>', $html[1]))->render();
$r->save($argv[2]); print_r($r->warnings());
