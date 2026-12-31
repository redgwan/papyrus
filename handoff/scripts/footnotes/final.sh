F=/tmp/claude-0/s/258799677505/scratchpad/footnotes; W=/home/user/papyrus/.claude/worktrees/agent-a68088351e985e5e3
timeout 900 php $F/ident.php $W > $F/id.new 2>&1; echo "ident: $(diff $F/id.base $F/id.new | grep -v footnotes.html | grep -c '^[<>]') differ of $(wc -l < $F/id.new)"
for x in $F/base $W; do for c in "render.php 60" "table.php 1500"; do echo "$c $x $(cd $x; valgrind --tool=cachegrind --cache-sim=no --cachegrind-out-file=/dev/null php tests/Performance/$c 2>&1 | grep refs)"; done; done
for x in $F/base $W; do for n in 5000 6000; do (cd $x; php -d memory_limit=128M tests/Performance/table.php $n; echo " $x"); done; done
(cd $W; php vendor/bin/phpunit --testsuite performance | tail -15)
echo END
