import subprocess
p='fixb/src/Layout/TableModels.php';s=open(p).read()
M=[("max($extra, $this->withinPixels($table, $this->specified($table, $style->width, 0.0)))","max($extra, $this->specified($table, $style->width, 0.0))"),
("$max = $this->withinPixels($table, $this->specified($table, $style->width, 0.0));","$max = $this->specified($table, $style->width, 0.0);"),
("$min = max($min, $max);\n        } elseif","$min = max($min, $breakWords ? 0.0 : $max);\n        } elseif"),
("$min = max($min, $max);\n        } elseif","\n        } elseif"),
("$style->maxWidth !== null || $style->minWidth->px > 0","$style->minWidth->px > 0"),
("$style->maxWidth !== null || $style->minWidth->px > 0","$style->maxWidth !== null"),
("$min = max($min, $this->withinPixels($table, 0.0));",""),
("            $max = $this->withinPixels($table, $max);",""),
("if (self::isPixels($style->maxWidth)) {\n            $width = min($width, $this->sp","if ($style->maxWidth !== null) {\n            $width = min($width, $this->sp"),
("$this->specified($table, $style->maxWidth, 0.0)","$style->maxWidth->px"),
("$style->minWidth->percent === 0.0 ? max($width, $this->specified($table, $style->minWidth, 0.0)) : $width","max($width, $this->specified($table, $style->minWidth, 0.0))"),
("max($width, $this->specified($table, $style->minWidth, 0.0)) : $width","max($width, $style->minWidth->px) : $width"),
]
for i,(o,n) in enumerate(M):
    assert o in s,i
    open(p,'w').write(s.replace(o,n,1))
    r=subprocess.run(['timeout','100','vendor/bin/phpunit','--no-coverage','--stop-on-failure','--filter','Table','tests/Unit/Layout'],capture_output=True,text=True,cwd='fixb');print(i,'killed' if r.returncode else 'SURVIVED',n[:90].strip(),flush=True)
open(p,'w').write(s)
r=subprocess.run(['timeout','100','vendor/bin/phpunit','--no-coverage','--filter','Table','tests/Unit/Layout'],capture_output=True,text=True,cwd='fixb');print('clean',r.returncode)
