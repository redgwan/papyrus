def sub(p,a,b,c=1):
    s=open(p).read()
    assert s.count(a)>=1,(p,a)
    open(p,'w').write(s.replace(a,b,c))
P='src/Layout/Positioner.php'
sub(P,"""                    // From where its first part starts to where its last part ends
                    $around[$area->box] = $known === null ? $rectangle
                        : [min($known[0], $rectangle[0]), $known[1], max($known[2], $rectangle[2]), $rectangle[3]];""","""                    // From where its first part starts to where its last part ends
                    $around[$area->box] = match (true) {
                        $known === null => $rectangle,
                        $area->box->style->direction === 'rtl' => [$rectangle[0], $known[1], $known[2], $rectangle[3]],
                        default => [$known[0], $known[1], $rectangle[2], $rectangle[3]],
                    };""")
P='tools/compare-positioning.php'
sub(P,"""'<div style="height:100px"><p class="r" style="'""","""'<div style="height:100px;width:300px"><p class="r" style="'""")
sub(P,"""<b class="r" style="left:7px">'.$w().'</b>""","""<span class="r" style="left:7px">'.$w().'</span>""")
s=open(P).read()
png='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
s=s.replace('data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==',png)
open(P,'w').write(s)
