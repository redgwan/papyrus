import subprocess,os,sys
R=os.environ['R']+'/mu/src/'
M=[
('Text/GlyphRun.php',"str_replace(self::JOINER, '', mb_scrub($texts[$start], 'UTF-8'))","mb_scrub($texts[$start], 'UTF-8')"),
('Pdf/PhpPdfFont.php',r"\x{AD}\x{FDD0}",r"\x{AD}"),
('Text/FontRegistry.php',"$cluster === GlyphRun::JOINER && $last === null","false"),
('Text/FontRegistry.php',"($cluster === GlyphRun::JOINER || preg_match","(false || preg_match"),
('Pdf/PhpPdfFont.php','str_replace(GlyphRun::JOINER, "\\u{200D}", $text)','$text'),
('Layout/InlineCollector.php',"&& $i === 0 ?","?"),
('Layout/InlineCollector.php',"&& $i === count($lines) - 1 ?","?"),
('Layout/LinesBesideFloats.php',"! $this->constraints->atPageTop && ",""),
('Layout/LinesBesideFloats.php',"! $this->context->isTop($this->space->y) && ",""),
('Layout/LinesBesideFloats.php',"if ($this->context->open[$i]->box->notes->isDropCap ?? false) {","if (false) {"),
('Layout/LinesBesideFloats.php',"        if ($isWhole) {\n            return false;\n        }\n        for","        for"),
('Layout/LinesBesideFloats.php',"$float->y + $float->height > $y + self::EPSILON","true"),
('Layout/LinesBesideFloats.php',"for ($i = $placed,","for ($i = 0,"),
('Paint/LinePainter.php',"($this->readOn[$box] ?? null)?->get() === $page","false"),
('Paint/LinePainter.php',"($this->readOn[$box] ?? null)?->get() === $page","isset($this->readOn[$box])"),
('Paint/LinePainter.php',"str_starts_with($item->text, ' ') ? rtrim($text) : $text","$text"),
('Paint/LinePainter.php',"$other->box === $box && $other->x > $item->x","false"),
('Pdf/PhpPdfBackend.php',"$command->readBefore !== '' && ! str_starts_with($command->text, $chunk)","false"),
('Pdf/PhpPdfBackend.php',"$x + $advance + mb_strlen($head, 'UTF-8') * $command->letterSpacing * self::PT_PER_PX","$x + $advance"),
('Pdf/PhpPdfBackend.php',"$pdf->beginActualText('');","$pdf->beginActualText('Z');"),
('Pdf/Engine/Page.php',"(str_ends_with($readBefore, ' ') ? 300 : 0)","0"),
('Pdf/Engine/Page.php',"$unread => '',","$unread => $text,"),
('Html/FirstLetters.php',"if ($this->taken->offsetExists($child)) {","if (false) {"),
('Html/FirstLetters.php',"if ($this->unknown->offsetExists($child)) {","if (false) {"),
('Html/FirstLetters.php',"abs($style->fontSize - $rest->style->fontSize) > 0.5","false"),
('Html/FirstLetters.php',"&& $rest->style->visible && $rest->style->color->alpha > 0 && $rest->style->fontSize > 0",""),
('Html/FirstLetters.php',"&& $style->visible && $style->color->alpha > 0 && $style->fontSize > 0",""),
('Html/FirstLetters.php',".(strspn($following, \" \\t\\r\\n\\f\") > 0 ? ' ' : '')",""),
('Html/FirstLetters.php',"$block->link = $parts[0][0][2];",""),
('Html/FirstLetters.php',"[$start, $end] = $style->direction === 'rtl' ? ['Right', 'Left'] : ['Left', 'Right'];","[$start, $end] = ['Left', 'Right'];"),
('Html/FirstLetters.php',"$this->holders[$parts[0][0][1]->style] ??= $this->holder($parts[0][0][1]->style)","$parts[0][0][1]->style"),
('Html/FirstLetters.php',"$child->style->display === 'inline-block'","false"),
('Html/BoxBuilder.php',"$this->floats = $this->firstLetters->apply($box, $element) || $this->floats;","$this->firstLetters->apply($box, $element);"),
('Html/BoxBuilder.php',"        $this->firstLetters($lettered);\n",""),
('Html/BoxBuilder.php',"                $this->firstLetters->unknown($text);\n            }\n        }\n        $this","            }\n        }\n        $this"),
('Css/Cascade.php',"if (isset($known[$signature])) {","if (false) {"),
('Css/Cascade.php',"$this->builder->build($winners, $userAgent, $parent, false)","$this->builder->build($winners, $userAgent, $parent, true)"),
('Text/FirstLetter.php',"if ($i === self::MAX_UNITS || ","if ("),
('Text/FirstLetter.php',"return $isCut ? null : [$start, -1, true];","return [$start, -1, true];"),
]
i0,i1=int(sys.argv[1]),int(sys.argv[2])
R=os.environ['R']+f'/{sys.argv[3]}/src/'
for i,(f,a,b) in list(enumerate(M))[i0:i1]:
    s=open(R+f).read()
    if a not in s: print(i,'NOT FOUND',f,a[:60],flush=True);continue
    open(R+f,'w').write(s.replace(a,b,1))
    try:
        o=subprocess.run(['php','vendor/bin/phpunit','--no-progress','--stop-on-failure','--filter','FirstLetter|DropCaps|ArchiveSample'],cwd=R+'..',capture_output=True,text=True,timeout=60).stdout
        r='survived' if 'OK (' in o else 'killed' if ('FAILURES' in o or 'ERRORS' in o) else 'other '+o[-150:].replace('\n',' ')
    except subprocess.TimeoutExpired: r='timeout'
    print(i,r,f,'|',a.strip()[:80].replace('\n',' '),flush=True)
    open(R+f,'w').write(s)
