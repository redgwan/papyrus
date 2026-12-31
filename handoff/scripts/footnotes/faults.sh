P=src/Paged/FootnotePages.php
t(){ echo "== $1"; PAPYRUS_FOOTNOTE_DOCUMENTS=30 timeout 60 php vendor/bin/phpunit --no-progress --filter "every_note" tests/Unit/Paged/FootnoteFuzzTest.php | grep -aE '^document|^Papyrus|OK|Logic|no end|Notes' | head -2; git checkout -q -- src; }
sed -i 's/\$this->begun\[\$note->index\] = true;/if ($note->index % 5) $this->begun[$note->index] = true;/' $P; git diff --quiet && echo NOCHANGE; t "count some calls again"
sed -i 's/if (! isset(\$notes\[\$i\]) || \$token !== null) {/if ($token !== null) {/' $P; git diff --quiet && echo NOCHANGE; t "forget waiting notes"
sed -i 's/if (\$room < -self::EPSILON) {/if (false) {/; s/\$room = min(\$room, \$this->area->limit(\$this->height) - \$used);/$room = $this->height;/' $P; git diff --quiet && echo NOCHANGE; t "accept without room"
sed -i 's/foreach (\$fragment->floats as \$float) {/foreach ([] as $float) {/' src/Paged/FootnoteCalls.php; git diff --quiet && echo NOCHANGE; t "do not walk floats"
