import subprocess,sys,os
F=sys.argv[3]+'/src/Layout/'
M=[
('BlockLayout.php',"min($bottom, max($childY, $limit))","$bottom"),
('BlockLayout.php',"$isCleared = true;",""),
('BlockLayout.php',"$context->keepEffects($open[$i], $child->style);",""),
('BlockLayout.php',"            $context->open = array_slice($context->open, 0, $open[$at]);",""),
('BlockLayout.php',"$at = $context !== null && $context->isResumed ? $at : $i;","$at = $i;"),
('BlockLayout.php',"$splitsAvoid = $splitsAvoid || $child->style->breakInside === 'avoid';",""),
('BlockLayout.php',"&& ! self::holdsFloats($fragment->children[$first - $start])",""),
('BlockLayout.php',"$token->resume?->withFloats([]))","null)"),
('BlockLayout.php',"$context->open = array_slice($context->open, 0, $open);\n            $end = $top;","$end = $top;"),
('BlockLayout.php',"&& $context->isEmpty() && $end <= $top && ! $constraints->atPageTop","&& $context->isEmpty() && $end <= $top && false"),
('BlockLayout.php',"&& ! $context->isTop($space->y + $childY)",""),
('BlockLayout.php',"&& ($context === null || $context->isEmpty());",";"),
('BlockLayout.php',"$before->with($this->topMargins($child, $width))->sum();","$pending->sum();"),
('BlockLayout.php',"for ($i = $at - 1; $i > $start && self::isOnlyFloats($children[$i]); $i--);","$i = $at - 1;"),
('BlockLayout.php',"if (! $top && isset($this->endsCleared[$box])) {","if (false) {"),
('BlockLayout.php',"! $passed->isEmpty() || $space->context->reaches($space->y)","$space->context->reaches($space->y)"),
('BlockLayout.php',"new Resume(width: $used)","null"),
('FloatArea.php',"max($y, $this->top), 0.0, $left, $right)","$y, 0.0, $left, $right)"),
('FloatArea.php',"max(0.0, $height)","$height"),
('FloatContext.php',"$this->moved === null || $this->moved === $side ? $side : Side::Both","$side"),
('FloatContext.php',"$this->limit - $this->reserve)","$this->limit)"),
('FloatEdge.php',"$next = $below < $current ? $top : $end;","$next = $end;"),
('FloatEdge.php',"while ($this->ends !== [] && $this->ends[count($this->ends) - 1] <= $bottom)","while (false)"),
('FloatPlacement.php',"$context->isWaiting || $y === INF","$y === INF"),
('FloatPlacement.php',"$isAlone && $margin > 0 && $margin + $this->blocks->leastHeight($box, $container) >= $room","false"),
('FloatPlacement.php',"|| $context->isTop($band->y);",";"),
('FloatPlacement.php',"$context->reach($band->y + $margin + $fragment->height + min(0.0, $below));",""),
('FloatPlacement.php',"$context->isResumed = $fragments !== [];",""),
('FloatPlacement.php',"$from = max($band->left, $left + $before);","$from = $band->left + $before;"),
('FloatPlacement.php',"$fragment->x -= $float->left;",""),
('FloatPlacement.php',"$token === null && $style->placement?->clear !== null","$style->placement?->clear !== null"),
('FloatRoom.php',"$this->below !== [] || (","("),
('FloatRoom.php',"if ($context->isWaiting) {","if (false) {"),
('LinesBesideFloats.php',"$tries < self::MAX_TRIES ? $line->height : INF","$tries < 1000 ? $line->height : INF"),
('LinesBesideFloats.php',"$style->direction === 'rtl' ? $this->constraints->width - $this->room->left - $this->room->width : $this->room->left","0.0"),
('LinesBesideFloats.php',"$this->context->open = array_slice($this->context->open, 0, $open);",""),
('LinesBesideFloats.php',"$this->steps->lines($token->child);",""),
('LinesBesideFloats.php',"if ($left < $style->widows) {","if (false) {"),
('LinesBesideFloats.php',"&& ! $this->context->isTop($this->space->y);",";"),
('LineSteps.php',"if ($number < $this->floats) {","if (false) {"),
('LineSteps.php',"$this->measurer->goOnAfter($from->indicLetter);",""),
('TableModels.php',"$left = $clear->holds(Side::Left) ? 0.0 : $left;",""),
('TableLayout.php',"foreach ([...$fragment->children, ...$fragment->floats] as $child) {\n            $child->y += $distance;","foreach ($fragment->children as $child) {\n            $child->y += $distance;"),
('TableLayout.php',"foreach ([...$fragment->children, ...$fragment->floats] as $child) {\n            $height","foreach ($fragment->children as $child) {\n            $height"),
('TableLayout.php'," || $cut[$id]->floats !== []",""),
('BlockLayout.php',"$y = $childY - $this->topMargins($child, $width)->sum();","$y = $childY;"),
('BlockLayout.php',"countBefore($token === null ? [] : self::floatsIn($box))","countBefore([])"),
('FloatContext.php',"&& $bottom > $y + 0.01",""),
('FloatContext.php',"$top < $y + $height - 0.01 && ",""),
('FloatContext.php',"if ($on === $side && ","if ("),
('WaitingFloats.php',"$this->sides === null || $this->sides === $side ? $side : Side::Both","$side"),
('BlockLayout.php',"$passed->areOn($clear)","! $passed->isEmpty()"),
('BlockLayout.php',"$isRtl = $style->direction === 'rtl';\n        $edge","$isRtl = false;\n        $edge"),
('BlockLayout.php',"$y + $top + $fragment->lines[0]->y","$y + $fragment->lines[0]->y"),
('FloatPlacement.php',"$others->left","0.0"),
('FloatPlacement.php',"$others->right","0.0"),
]
a,b=int(sys.argv[1]),int(sys.argv[2])
for i,(f,o,n) in list(enumerate(M))[a:b]:
    p=F+f;s=open(p).read()
    if s.count(o)<1: print(i,'NOTFOUND',f,o[:60],flush=True);continue
    open(p,'w').write(s.replace(o,n,1))
    try:
        r=subprocess.run(['timeout','120','vendor/bin/phpunit','--no-coverage','--stop-on-failure','--filter','Float|LineSteps|BlockLayout|TableLayout','tests/Unit/Layout'],capture_output=True,text=True,cwd=sys.argv[3])
        res='killed' if r.returncode else 'SURVIVED'
        if res=='SURVIVED':
            r=subprocess.run(['timeout','120','vendor/bin/phpunit','--no-coverage','--stop-on-failure','tests/EndToEnd/FloatsTest.php'],capture_output=True,text=True,cwd=sys.argv[3])
            res='killed-e2e' if r.returncode else 'SURVIVED'
    finally: open(p,'w').write(s)
    print(i,res,f,o[:70].replace('\n',' '),flush=True)
