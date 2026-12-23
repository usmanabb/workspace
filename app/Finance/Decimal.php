<?php

declare(strict_types=1);

/** Exact base-10 arithmetic with half-up rounding and no floating-point conversion. */
final class Decimal
{
    public static function normalize(string|int $value, int $scale): string
    {
        [$negative,$digits,$sourceScale] = self::parse((string) $value);
        $digits = self::rescale($digits, $sourceScale, $scale, $negative);
        return self::format($negative, $digits, $scale);
    }

    public static function add(string|int $left, string|int $right, int $scale): string
    {
        [$ln,$ld] = self::scaled($left,$scale); [$rn,$rd] = self::scaled($right,$scale);
        if ($ln === $rn) return self::format($ln,self::addAbs($ld,$rd),$scale);
        $cmp=self::compareAbs($ld,$rd);
        if ($cmp===0) return self::format(false,'0',$scale);
        return $cmp>0 ? self::format($ln,self::subAbs($ld,$rd),$scale) : self::format($rn,self::subAbs($rd,$ld),$scale);
    }

    public static function subtract(string|int $left, string|int $right, int $scale): string
    {
        $right=(string)$right;
        return self::add($left, str_starts_with($right,'-') ? substr($right,1) : '-'.$right, $scale);
    }

    public static function multiply(string|int $left, string|int $right, int $scale): string
    {
        [$ln,$ld,$ls]=self::parse((string)$left); [$rn,$rd,$rs]=self::parse((string)$right);
        $digits=self::mulAbs($ld,$rd);
        $digits=self::rescale($digits,$ls+$rs,$scale,$ln xor $rn);
        return self::format($ln xor $rn,$digits,$scale);
    }

    public static function divide(string|int $left, string|int $right, int $scale): string
    {
        [$ln,$ld,$ls]=self::parse((string)$left); [$rn,$rd,$rs]=self::parse((string)$right);
        if ($rd==='0') throw new DivisionByZeroError('Cannot divide by zero.');
        $power=$scale+$rs-$ls;
        if ($power>=0) $ld.=str_repeat('0',$power); else $rd.=str_repeat('0',-$power);
        [$quotient,$remainder]=self::divmodAbs($ld,$rd);
        if (self::compareAbs(self::mulAbs($remainder,'2'),$rd)>=0) $quotient=self::addAbs($quotient,'1');
        return self::format($ln xor $rn,$quotient,$scale);
    }

    public static function compare(string|int $left, string|int $right, int $scale): int
    {
        [$ln,$ld]=self::scaled($left,$scale); [$rn,$rd]=self::scaled($right,$scale);
        if ($ln!==$rn) return $ln?-1:1;
        $cmp=self::compareAbs($ld,$rd);
        return $ln?-$cmp:$cmp;
    }

    private static function scaled(string|int $value,int $scale): array
    {
        [$negative,$digits,$sourceScale]=self::parse((string)$value);
        return [$negative,self::rescale($digits,$sourceScale,$scale,$negative)];
    }

    private static function parse(string $value): array
    {
        $value=trim($value);
        if (!preg_match('/^([+-]?)(\d+)(?:\.(\d+))?$/',$value,$m)) throw new InvalidArgumentException('Invalid decimal value.');
        $fraction=$m[3]??''; $digits=ltrim($m[2].$fraction,'0');
        return [$m[1]==='-'&&$digits!=='',$digits===''?'0':$digits,strlen($fraction)];
    }

    private static function rescale(string $digits,int $from,int $to,bool $negative): string
    {
        if ($to<0||$to>12) throw new InvalidArgumentException('Unsupported decimal scale.');
        if ($from<$to) return self::trim($digits.str_repeat('0',$to-$from));
        if ($from===$to) return self::trim($digits);
        $cut=$from-$to; $padded=str_pad($digits,$cut+1,'0',STR_PAD_LEFT); $keep=substr($padded,0,-$cut); $discard=substr($padded,-$cut);
        if ($discard!=='' && $discard[0]>='5') $keep=self::addAbs($keep,'1');
        return self::trim($keep);
    }

    private static function format(bool $negative,string $digits,int $scale): string
    {
        $digits=self::trim($digits); $negative=$negative&&$digits!=='0';
        if ($scale===0) return ($negative?'-':'').$digits;
        $digits=str_pad($digits,$scale+1,'0',STR_PAD_LEFT);
        return ($negative?'-':'').substr($digits,0,-$scale).'.'.substr($digits,-$scale);
    }

    private static function trim(string $digits): string { $digits=ltrim($digits,'0'); return $digits===''?'0':$digits; }
    private static function compareAbs(string $a,string $b): int { $a=self::trim($a);$b=self::trim($b);return strlen($a)<=>strlen($b) ?: strcmp($a,$b); }
    private static function addAbs(string $a,string $b): string { $carry=0;$out='';for($i=strlen($a)-1,$j=strlen($b)-1;$i>=0||$j>=0||$carry;$i--,$j--){$sum=($i>=0?(int)$a[$i]:0)+($j>=0?(int)$b[$j]:0)+$carry;$out=($sum%10).$out;$carry=intdiv($sum,10);}return self::trim($out); }
    private static function subAbs(string $a,string $b): string { $borrow=0;$out='';for($i=strlen($a)-1,$j=strlen($b)-1;$i>=0;$i--,$j--){$v=(int)$a[$i]-($j>=0?(int)$b[$j]:0)-$borrow;if($v<0){$v+=10;$borrow=1;}else$borrow=0;$out=$v.$out;}return self::trim($out); }
    private static function mulAbs(string $a,string $b): string { if($a==='0'||$b==='0')return'0';$result='0';$zeros='';for($j=strlen($b)-1;$j>=0;$j--){$carry=0;$row='';$digit=(int)$b[$j];for($i=strlen($a)-1;$i>=0;$i--){$v=(int)$a[$i]*$digit+$carry;$row=($v%10).$row;$carry=intdiv($v,10);}if($carry)$row=$carry.$row;$result=self::addAbs($result,$row.$zeros);$zeros.='0';}return self::trim($result); }
    private static function divmodAbs(string $a,string $b): array { $a=self::trim($a);$b=self::trim($b);$q='';$r='0';for($i=0,$n=strlen($a);$i<$n;$i++){$r=self::trim(($r==='0'?'':$r).$a[$i]);$digit=0;while(self::compareAbs($r,$b)>=0){$r=self::subAbs($r,$b);$digit++;}$q.=(string)$digit;}return[self::trim($q),self::trim($r)]; }
}
