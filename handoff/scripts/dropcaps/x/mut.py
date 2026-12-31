import subprocess
W='/home/user/papyrus/.claude/worktrees/agent-a034970039868c976/'
M=[('src/Layout/LinesBesideFloats.php',"$float->y + $float->height > $y + self::EPSILON","true"),
('src/Html/BoxBuilder.php',"        $this->firstLetters($lettered);\n",""),
('src/Html/BoxBuilder.php',"                $this->firstLetters->unknown($text);\n","                \n"),
('src/Html/FirstLetters.php',"if ($this->unknown->offsetExists($child)) {","if (false) {"),
('src/Paint/LinePainter.php',"($this->readOn[$box] ?? null)?->get() === $page","isset($this->readOn[$box])"),
('src/Pdf/PhpPdfBackend.php'," + mb_strlen($head, 'UTF-8') * $command->letterSpacing * self::PT_PER_PX",""),
('src/Html/FirstLetters.php',"[$start, $end] = $style->direction === 'rtl' ? ['Right', 'Left'] : ['Left', 'Right'];","[$start, $end] = ['Left', 'Right'];"),
('src/Html/FirstLetters.php',"&& $rest->style->visible && $rest->style->color->alpha > 0 && $rest->style->fontSize > 0",""),
('src/Html/FirstLetters.php',"&& $style->visible && $style->color->alpha > 0 && $style->fontSize > 0",""),
('src/Text/FirstLetter.php',"if ($i === self::MAX_UNITS || ","if ("),
]
for f,a,b in M:
    s=open(W+f).read()
    if a not in s: print('NOT FOUND',a); continue
    open(W+f,'w').write(s.replace(a,b,1))
    try:
        o=subprocess.run('timeout 200 php vendor/bin/phpunit --no-progress --filter "FirstLetter|DropCaps"',shell=True,cwd=W,capture_output=True,text=True).stdout
        print('killed' if ('FAILURES' in o or 'ERRORS' in o) else 'SURVIVED' if 'OK (' in o else o[-200:], a[:70].strip())
    finally: open(W+f,'w').write(s)
