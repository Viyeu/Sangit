<?php
defined('ABSPATH') || exit;
/** Bounded strict JSON decoder. PHP validates syntax/UTF-8; scanner detects decoded duplicate object keys.
 * No I/O. Rejects ambiguous or unsupported input instead of repairing it.
 */
final class AISEOS_SEO_P6B_JSON {
    private $s;
    private $i=0;
    private $len;
    private $nodes=0;
    private function __construct(string $s){$this->s=$s;$this->len=strlen($s);}
    public static function decode(string $s,int $cap){
        if($cap<1||$cap>1048576||strlen($s)>$cap||$s==='')throw new RuntimeException('json_bound');
        $value=json_decode($s,false,16,JSON_THROW_ON_ERROR);
        $scan=new self($s);
        $scan->value(0);$scan->space();
        if($scan->i!==$scan->len)throw new RuntimeException('json_trailing');
        return $value;
    }
    private function space(): void {
        $this->i+=strspn($this->s," \t\r\n",$this->i);
    }
    private function take(string $c): void {
        $this->space();
        if(($this->s[$this->i]??null)!==$c)throw new RuntimeException('json_token');
        $this->i++;
    }
    private function str(): string {
        $this->space();$start=$this->i;$this->take('"');
        while($this->i<$this->len){
            $c=$this->s[$this->i++];
            if($c==='\\'){$this->i++;continue;}
            if($c==='"'){
                $v=json_decode(substr($this->s,$start,$this->i-$start),false,16,JSON_THROW_ON_ERROR);
                if(!is_string($v))throw new RuntimeException('json_string');
                return $v;
            }
        }
        throw new RuntimeException('json_string');
    }
    private function value(int $depth): void {
        if($depth>14||++$this->nodes>30000)throw new RuntimeException('json_complexity');
        $this->space();$c=$this->s[$this->i]??'';
        if($c==='{'){
            $this->i++;$this->space();$seen=[];
            if(($this->s[$this->i]??'')==='}'){$this->i++;return;}
            while(true){
                $key='k:'.$this->str();
                if(isset($seen[$key]))throw new RuntimeException('duplicate_json_key');
                $seen[$key]=true;
                $this->take(':');$this->value($depth+1);$this->space();
                if(($this->s[$this->i]??'')==='}'){$this->i++;return;}
                $this->take(',');
            }
        }
        if($c==='['){
            $this->i++;$this->space();
            if(($this->s[$this->i]??'')===']'){$this->i++;return;}
            while(true){
                $this->value($depth+1);$this->space();
                if(($this->s[$this->i]??'')===']'){$this->i++;return;}
                $this->take(',');
            }
        }
        if($c==='"'){$this->str();return;}
        $n=strcspn($this->s," \t\r\n,]}",$this->i);
        if($n===0)throw new RuntimeException('json_scalar');
        $this->i+=$n;
    }
}
