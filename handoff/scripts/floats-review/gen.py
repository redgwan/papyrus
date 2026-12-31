for f in ['fz.php','fs.php','ft.php','fzt.php']:
    n=open(f).read()
    for a,b in [("function box($d){$s='';","function box($d){$s=$this->part();"),("$s='float:'","$s=$this->part().'float:'"),
     ("public $long;\n","public $long;\n function part(){if($this->parts===null)$this->parts=$this->i(1,3)>1;if(!$this->parts||!$this->c(4))return '';$v=1000+(++$this->pp);$this->reset[]=[$v,$this->n];return 'counter-'.$this->o(['reset','reset','set']).':page '.$v*100 .';';} public $parts=null;public $pp=0;public $reset=[];\n"),
     ("@page{size:","@page{@bottom-center{content:'PG' counter(page) 'E';font:10px/10px Ahem;width:300px}size:"),
     (" $stat['words']+=$g->n;",""" $stat['words']+=$g->n;$first=[];foreach($g->reset as[$v,$i]){$q=$seen[sprintf('W%04d',$i)][0]['p']??null;if($q!==null)$first[$q]=$v*100;}
 $num=0;foreach($pg as $p=>$q){$num++;$txt=implode(' ',array_column($q['words'],'text'));if(!preg_match('/PG(\\d+)E/',$txt,$mm)){$bad[]="NONUM page $p";continue;}$got=(int)$mm[1];$stat['nums']=($stat['nums']??0)+1;
  $exp=$first[$p]??$num;if($got!==$exp){$stat['numdiff']=($stat['numdiff']??0)+1;if($show)echo "page $p shows $got, first words say $exp\\n";}$num=$got;}""")]:
        assert a in n,(f,a); n=n.replace(a,b)
    if f[-5]=='t' : n=n.replace("list-style:none;","list-style:decimal;")
    open('p_'+f,'w').write(n)
