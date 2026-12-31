<?php
require $argv[1].'/vendor/autoload.php';
Papyrus\Papyrus::html(file_get_contents($argv[2]))->render();
