for k in $(php -r 'echo implode(" ",array_keys(require getenv("N")."/hostile.php"));'); do timeout 100 php -d memory_limit=128M $N/hrun.php $k 2>&1 | cut -c1-220 | tail -2 || echo "$k TIMEOUT"; done
