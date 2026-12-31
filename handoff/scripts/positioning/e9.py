def sub(p,a,b,c=1):
    s=open(p).read()
    assert s.count(a)>=1,(p,a)
    open(p,'w').write(s.replace(a,b,c))
P='src/Layout/Positioner.php'
sub(P,"""        $root = $this->visit($root, $left, $top, $width, $height, $area, $area);

        $added = [];
        // Those whose containing block has no part on this page, the page area among them.
        while ($this->due !== []) {
            $due = $this->due;
            $this->due = [];
            foreach ($due as $list) {
                foreach ($list as $waiting) {
                    $this->resume($waiting, $waiting->key === null ? $area : null, $added);
                }
            }
        }
        $fixed = [];""","""        $goesOn = $root->breakToken !== null;
        $root = $this->visit($root, $left, $top, $width, $height, $area, $area);

        $added = [];
        // Those whose containing block has no part in the flow here, the page area among them. The
        // parts of boxes go first, as the containing block of what waits may stand in one.
        while (($waiting = $this->nextPart()) !== null) {
            $this->resume($waiting, $waiting->key === null ? $area : null, $added);
        }
        $due = $this->due;
        $this->due = [];
        foreach ($due as $list) {
            foreach ($list as $waiting) {
                if ($waiting->staticX === null) {
                    $this->resume($waiting, $waiting->key === null ? $area : null, $added);
                } elseif ($goesOn || $this->waiting !== []) {
                    $this->waiting[] = $waiting;
                } else {
                    // Its containing block has no further part after all: it stays where it stood.
                    $waiting->staticY = min($height, $waiting->staticY);
                    $this->resume($waiting, $area, $added);
                }
            }
        }
        $fixed = [];""")
sub(P,"""    /**
     * @param  list<Fragment>  $fragments  In page coordinates""","""    /** Takes a part of a box that goes on from those still due, those that end with their block aside. */
    private function nextPart(): ?Waiting
    {
        foreach ($this->due as $key => $list) {
            foreach ($list as $i => $waiting) {
                if ($waiting->staticX === null && ($waiting->bottom === null || $waiting->key === null)) {
                    unset($this->due[$key][$i]);
                    if ($this->due[$key] === []) {
                        unset($this->due[$key]);
                    }

                    return $waiting;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<Fragment>  $fragments  In page coordinates""")
