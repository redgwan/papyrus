def sub(p,a,b,c=1):
    s=open(p).read()
    assert s.count(a)>=1,(p,a)
    open(p,'w').write(s.replace(a,b,c))
sub('src/Layout/BlockLayout.php',"""    /** Lays out the root box,""","""    /** For boxes out of the flow on a page whose root is not laid out, below the end of the flow. */
    public function onPage(float $width, float $height): void
    {
        $this->page = [$width, $height];
    }

    /** Lays out the root box,""")
sub('src/Layout/Positioner.php',"""        $this->layout = $layout;""","""        $this->layout = $layout;
        $layout->onPage($width, $height);""")
