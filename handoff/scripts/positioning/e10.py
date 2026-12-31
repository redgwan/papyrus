def sub(p,a,b,c=1):
    s=open(p).read()
    assert s.count(a)>=1,(p,a)
    open(p,'w').write(s.replace(a,b,c))
P='src/Layout/Positioner.php'
sub(P,"""        [$holders, $shifts] = $this->inline[$box] ??= $this->read($box);""","""        [$holders, $shifts, $isEmpty] = $this->inline[$box] ??= $this->read($box);""")
sub(P,"""                // A block with no line at all: one that only has not got its lines onto this page does not count.
                if ($fragment->lines === [] && $fragment->isFirst && $fragment->isLast && $fragment->breakToken === null) {""","""                // A block that never has a line, as nothing else is in it.
                if ($isEmpty && $fragment->isFirst) {""")
sub(P,"""        $isBroken = false;
        while""","""        $isBroken = false;
        $isEmpty = true;
        while""")
sub(P,"""                $isBroken = true;
                $trailing = [];""","""                $isBroken = true;
                $isEmpty = false;
                $trailing = [];""")
sub(P,"""                $isBroken = false;
                $trailing = [];
            }""","""                $isBroken = false;
                $isEmpty = false;
                $trailing = [];
            }""")
sub(P,"""        return [$result, $shifts];""","""        return [$result, $shifts, $isEmpty];""")
sub(P,"""     * what each inline element, text and picture is shifted by.
     *
     * @return array{list<array{Box, Box|null, bool}>, \\WeakMap<Box, list<Placement>>}""","""     * what each inline element, text and picture is shifted by, and whether there is nothing else.
     *
     * @return array{list<array{Box, Box|null, bool}>, \\WeakMap<Box, list<Placement>>, bool}""")
sub(P,"""    /** @var \\WeakMap<Box, array{list<array{Box, Box|null, bool}>, \\WeakMap<Box, list<Placement>>}> What""","""    /** @var \\WeakMap<Box, array{list<array{Box, Box|null, bool}>, \\WeakMap<Box, list<Placement>>, bool}> What""")
