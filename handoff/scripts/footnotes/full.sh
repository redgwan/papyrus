# all suites in four parallel parts
cd ${1:-/home/user/papyrus}; S=/tmp/claude-0/s/258799677505/scratchpad; L=/tmp/claude-0/s/258799677505/scratchpad/footnotes/full; mkdir -p $L; P="php vendor/bin/phpunit"
($P --testsuite unit --exclude-filter 'Shaping|Table|Unit.(Paged|Layout|Paint|Pdf)' >$L/a.log 2>&1; php tools/wpt.php >$L/w.log 2>&1)&
($P --testsuite unit --filter 'Unit.(Paged|Layout|Paint|Pdf)' --exclude-filter 'Shaping|Table' >$L/b.log 2>&1; $P --testsuite integration,visual --exclude-filter 'Shaping|Table' >$L/c.log 2>&1)&
($P --testsuite unit,integration --filter 'Shaping|Table' >$L/d.log 2>&1)&
(PAPYRUS_VERAPDF=$S/vera.sh $P --testsuite end-to-end >$L/e.log 2>&1; php vendor/bin/phpstan analyse --memory-limit=1G --no-progress --error-format=raw >$L/p.log 2>&1)&
wait; for f in a b c d e; do echo "$f: $(grep -aE '^[0-9]+\) |Tests:|OK \(|Fatal' $L/$f.log | head -5 | tr '\n' ' ')"; done; tail -1 $L/w.log; echo "phpstan $(grep -c 'identifier=' $L/p.log)"
