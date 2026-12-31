def sub(p,a,b,c=1):
    s=open(p).read()
    assert s.count(a)>=1,(p,a)
    open(p,'w').write(s.replace(a,b,c))
P='src/Html/BoxBuilder.php'
sub(P,"$this->holder($parent, $placement->inline ?? false)","$this->holder($parent, $placement->inline)")
sub(P,"""            $holder->children = [$box];
            $out[$i] = $holder;""","""            $holder->children = [$box];
            array_splice($out, $i, 1, [$holder]);""")
P='src/Layout/LineComposer.php'
sub(P,"""        foreach ($this->align() as $i => $shift) {
            $items[$i]['shift'] = $shift;
        }""","""        foreach ($this->align() as $i => $shift) {
            if (isset($items[$i])) {
                $items[$i]['shift'] = $shift;
            }
        }""")
P='src/Layout/Positioner.php'
sub(P,"""$aligned === 'right' || ($rtl && $aligned !== 'left') || ($rtl && $aligned === null) => $left + $width,""","""$aligned === 'right' || ($rtl && $aligned !== 'left') => $left + $width,""")
sub(P,"""        foreach ($trailing as $i => $_) {
            $holders[$i][2] = true;
        }

        return [$holders, $shifts];""","""        $result = [];
        foreach ($holders as $i => [$holder, $around]) {
            $result[] = [$holder, $around, isset($trailing[$i])];
        }

        return [$result, $shifts];""")
sub(P,"""                $holders[] = [$box, $around, false];""","""                $holders[] = [$box, $around];""")
sub(P,"""                if ($isPercent($style->$name)) {
                    $changes[$name] = new Length(max(0.0, $style->$name->resolve($whole)));
                }""","""                $length = $style->$name;
                if ($length !== null && $length->percent !== 0.0) {
                    $changes[$name] = new Length(max(0.0, $length->resolve($whole)));
                }""")
sub(P,"""            $x = $l + ($marginLeft ?? 0.0);
        } else {""","""            $x = $l + $marginLeft;
        } else {""")
P='src/Paint/Painter.php'
sub(P,"""                $this->found[$slot] = [$fragment->box->style->placement->zIndex ?? 0, $page->commands];
                $page->commands = $kept;
            }""","""                array_splice($this->found, $slot, 1, [[$fragment->box->style->placement->zIndex ?? 0, $page->commands]]);
                $page->commands = $kept;
            }""")
sub(P,"""            $this->found[$slot] = [$fragment->box->style->placement->zIndex ?? 0, $page->commands];
            $page->commands = $kept;
        } else {""","""            array_splice($this->found, $slot, 1, [[$fragment->box->style->placement->zIndex ?? 0, $page->commands]]);
            $page->commands = $kept;
        } else {""")
sub('tests/Unit/Html/HtmlTestCase.php',"""            BoxKind::Float => 'float',
""","""            BoxKind::Float => 'float',
            BoxKind::Atomic => 'atomic',
            BoxKind::Positioned => 'positioned',
""")
P='tests/EndToEnd/CssSupportTest.php'
sub(P,"""foreach (['position: absolute', 'top: 0', 'z-index: 1',
            'text-shadow""","""foreach (['text-shadow""")
sub(P,"""        foreach (['inline-block', 'inline-flex', 'inline-grid', 'contents', 'flex', 'grid'] as $value) {""","""        foreach (['inline-flex', 'inline-grid', 'contents', 'flex', 'grid'] as $value) {""")
sub(P,"""        yield 'display: inline-table' => ['.t { display: inline-table }', 'Unsupported display value "inline-table"'];
""","""        yield 'position: sticky' => ['.t { position: sticky; top: 0 }', 'position: sticky'];
""")
sub(P,"""        yield 'position: running()' => $on('position: running(r)');
""","""        yield 'position: running()' => $on('position: running(r)');
        yield 'position: relative' => $on('position: relative; top: 4px');
        yield 'position: absolute' => $on('position: absolute; left: 40px');
        yield 'position: fixed' => $on('position: fixed; bottom: 0');
        yield 'display: inline-block' => $on('display: inline-block; width: 50px');
        yield 'display: inline-table' => $on('display: inline-table; width: 50px');
""")
P='tests/EndToEnd/CountersTest.php'
sub(P,"""$result = self::render('p { position: absolute } div { position: static }', '<p>x</p>');

        self::assertSame(['Ignored unsupported CSS property "position"'], $result->warnings());""","""$result = self::render('p { position: page } div { position: static }', '<p>x</p>');

        self::assertSame(['Ignored unsupported CSS property "position"'], $result->warnings());""")
P='tests/Unit/Css/StyleBuilderTest.php'
sub(P,"#b { display: inline-block } #c","#b { display: inline-flex } #c")
P='tools/css-table/values.php'
sub(P,"""    'margin-top' => $margin,""","""    'top' => $margin,
    'right' => $margin,
    'bottom' => $margin,
    'left' => $margin,
    'inset-block-start' => $margin,
    'inset-block-end' => $margin,
    'inset-inline-start' => $margin,
    'inset-inline-end' => $margin,
    'inset' => ['0', 'auto', '10px 20px', '1px 2px 3px 4px'],
    'inset-block' => ['0', '10px 20px'],
    'inset-inline' => ['0', '10px 20px'],
    'margin-top' => $margin,""")
