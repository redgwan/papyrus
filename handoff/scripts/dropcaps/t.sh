cd /home/user/papyrus/.claude/worktrees/agent-a034970039868c976
for f in tests/Unit/Text/FirstLetterTest.php tests/EndToEnd/DropCapsTest.php tests/Integration/FirstLetterTest.php; do timeout 200 php vendor/bin/phpunit --no-progress $f 2>&1 | grep -a "^[0-9]*) \|Tests:\|^OK\|OK (\|^-\|^+"; done
