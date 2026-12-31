import subprocess
M=[('Css/Cascade.php',"($isTable ? 't' : '').",""),('Css/StyleBuilder.php',"if ($isTable && str_starts_with($fields['textAlign'], '-webkit-')) {","if (false) {"),('Css/StyleBuilder.php',"if ($isTable && str_starts_with($fields['textAlign'], '-webkit-')) {","if ($isTable) {"),
('Css/Cascade.php',"$isTable = $element->localName === 'table';","$isTable = true;"),
('Html/BoxBuilder.php',"substr($parent->textAlign, 8)","'center'"),('Html/BoxBuilder.php',"$style->marginLeft !== null && $style->marginRight !== null && str_starts_with","str_starts_with"),
('Html/PresentationalHints.php',"$align === 'middle' ? 'center' : $align","$align"),("Html/PresentationalHints.php","|| $name[0] === 'h' ",""),("Html/PresentationalHints.php","$align === 'justify' || ",""),
('Html/TableFixup.php',"'direction' => $parent->direction, 'textAlign' => $parent->textAlign,","'direction' => $parent->direction,"),('Html/TableFixup.php',"$this->wrap($table, $style)","$this->wrap($table, $table->style)"),
('Layout/BlockLayout.php',"BoxSizes::borderBoxWidth($child->style, $width), $box->style->textAlign,","BoxSizes::borderBoxWidth($child->style, $width), 'start',"),
('Layout/BoxSizes.php',"$end === null ? 0.0 : max","max"),('Layout/BoxSizes.php',"'-webkit-left' => $rtl ? $free : 0.0","'-webkit-left' => 0.0"),('Layout/BoxSizes.php',"'-webkit-right' => $rtl ? 0.0 : $free","'-webkit-right' => $free"),
('Layout/BoxSizes.php',"$start + ($end === null ? 0.0 : max(0.0, match","$start + ($end === null ? 0.0 : max(-9999.0, match"),
('Layout/LineComposer.php',"'left', '-webkit-left' => 'left'","'left' => 'left'"),('Layout/LineComposer.php',"'right', '-webkit-right' => 'right'","'right' => 'right'"),
('Css/Properties.php',"'-webkit-left', '-webkit-right', ",""),
('../resources/ua.css',"text-align: -webkit-center }\ncol","text-align: center }\ncol"),
('Layout/TableModels.php',"0.0)), $extra + self::pixels($this->firstRow($table)))","0.0)), $extra)"),('Layout/TableModels.php',"0.0)), $extra + self::pixels($this->firstRow($table)))","0.0)), self::pixels($this->firstRow($table)))"),
('Layout/TableModels.php',"$value === null || $value[1] !== 0.0 ?","$value === null ?"),]
for i,(f,o,n) in enumerate(M):
    p='fixb/src/'+f;s=open(p).read()
    if o not in s: print(i,'NOTFOUND');continue
    open(p,'w').write(s.replace(o,n,1))
    k=[]
    for a in (['--filter','Align|Table[^I]|BoxBuilder|Hint|Style|Cascade','--exclude-filter','UpToDate','tests/Unit'],['--filter','testAlign|overflow|Table','tests/EndToEnd/CssSupportTest.php']):
        r=subprocess.run(['timeout','150','vendor/bin/phpunit','--no-coverage','--stop-on-failure',*a],capture_output=True,text=True,cwd='fixb')
        k.append(r.returncode)
        if r.returncode:break
    open(p,'w').write(s);print(i,'killed' if any(k) else 'SURVIVED',f,n[:80],flush=True)
r=subprocess.run(['vendor/bin/phpunit','--no-coverage','--filter','Align|Table[^I]|BoxBuilder|Hint|Style|Cascade','--exclude-filter','UpToDate','tests/Unit'],capture_output=True,text=True,cwd='fixb');print(r.stdout[-300:])
