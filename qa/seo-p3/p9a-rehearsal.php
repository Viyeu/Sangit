<?php
defined('ABSPATH') || exit;
/** P9A transaction rehearsal. Only an in-memory synthetic SQLite database.
 * No WordPress writes, no external paths, no arbitrary proposal, no production execution.
 */
final class AISEOS_SEO_P9A_Rehearsal {
    private $db;
    private const BEFORE='QA formatting example';
    private const AFTER='QA formatting example — section 1';
    private static function enabled(): bool {
        return PHP_SAPI==='cli'&&defined('AISEOS_P9_SYNTHETIC_QA')&&AISEOS_P9_SYNTHETIC_QA===true;
    }
    private static function result(string $status,string $reason,array $extra=[]): array {
        return array_merge(['status'=>$status,'reason'=>$reason,'synthetic'=>true,'live_eligible'=>false,
            'decision'=>'NO_OP','execution_allowed'=>false,'production_write'=>false],$extra);
    }
    public function __construct(){
        if(!self::enabled())return;
        $this->db=new SQLite3(':memory:');
        $this->db->enableExceptions(true);
        $this->db->exec('CREATE TABLE sample(id INTEGER PRIMARY KEY CHECK(id=1),body TEXT NOT NULL)');
        $this->db->exec('CREATE TABLE journal(id INTEGER PRIMARY KEY CHECK(id=1),before_body TEXT NOT NULL,before_sha TEXT NOT NULL,after_sha TEXT NOT NULL,state TEXT NOT NULL)');
        $stmt=$this->db->prepare('INSERT INTO sample VALUES(1,:body)');$stmt->bindValue(':body',self::BEFORE,SQLITE3_TEXT);$r=$stmt->execute();$r->finalize();$stmt->close();
    }
    public function snapshot(): array {
        if(!$this->db)return self::result('blocked','qa_only');
        return self::result('observed','qa_snapshot',['body_sha'=>hash('sha256',$this->db->querySingle('SELECT body FROM sample WHERE id=1')),
            'journal_count'=>(int)$this->db->querySingle('SELECT COUNT(*) FROM journal'),
            'journal_state'=>$this->db->querySingle('SELECT state FROM journal WHERE id=1')]);
    }
    public function apply(string $expectedSha,bool $simulateFailure=false): array {
        if(!$this->db||!self::enabled())return self::result('blocked','qa_only');
        $tx=false;
        try{
            $this->db->exec('BEGIN IMMEDIATE');$tx=true;
            $body=$this->db->querySingle('SELECT body FROM sample WHERE id=1');
            $sha=hash('sha256',$body);$after=hash('sha256',self::AFTER);
            if($this->db->querySingle('SELECT COUNT(*) FROM journal')!==0||$body!==self::BEFORE||!hash_equals($sha,$expectedSha)){
                $this->db->exec('ROLLBACK');$tx=false;return self::result('blocked','state_or_sha');
            }
            $s=$this->db->prepare("INSERT INTO journal VALUES(1,:body,:before,:after,'applied')");
            foreach([':body'=>$body,':before'=>$sha,':after'=>$after] as $k=>$v)$s->bindValue($k,$v,SQLITE3_TEXT);
            $r=$s->execute();$r->finalize();$s->close();
            $s=$this->db->prepare('UPDATE sample SET body=:after WHERE id=1 AND body=:before');
            $s->bindValue(':after',self::AFTER,SQLITE3_TEXT);$s->bindValue(':before',$body,SQLITE3_TEXT);
            $r=$s->execute();$r->finalize();$s->close();
            if($this->db->changes()!==1||$simulateFailure||hash('sha256',$this->db->querySingle('SELECT body FROM sample WHERE id=1'))!==$after)
                throw new RuntimeException('fixture failure');
            $this->db->exec('COMMIT');$tx=false;
            return self::result('rehearsed','qa_apply',['before_sha'=>$sha,'after_sha'=>$after]);
        }catch(Throwable $e){if($tx)$this->db->exec('ROLLBACK');return self::result('blocked','transaction_failed');}
    }
    public function rollback(string $expectedAfterSha): array {
        if(!$this->db||!self::enabled())return self::result('blocked','qa_only');
        $tx=false;
        try{
            $this->db->exec('BEGIN IMMEDIATE');$tx=true;
            $j=$this->db->querySingle('SELECT * FROM journal WHERE id=1',true);
            $body=$this->db->querySingle('SELECT body FROM sample WHERE id=1');
            if(($j['state']??null)!=='applied'||!hash_equals($j['after_sha'],hash('sha256',$body))||
                !hash_equals($j['after_sha'],$expectedAfterSha)||!hash_equals($j['before_sha'],hash('sha256',$j['before_body']))){
                $this->db->exec('ROLLBACK');$tx=false;return self::result('blocked','state_or_sha');
            }
            $s=$this->db->prepare('UPDATE sample SET body=:before WHERE id=1 AND body=:after');
            $s->bindValue(':before',$j['before_body'],SQLITE3_TEXT);$s->bindValue(':after',$body,SQLITE3_TEXT);
            $r=$s->execute();$r->finalize();$s->close();
            if($this->db->changes()!==1||hash('sha256',$this->db->querySingle('SELECT body FROM sample WHERE id=1'))!==$j['before_sha'])throw new RuntimeException('restore mismatch');
            $this->db->exec("UPDATE journal SET state='rolled_back' WHERE id=1 AND state='applied'");
            if($this->db->changes()!==1)throw new RuntimeException('journal mismatch');
            $this->db->exec('COMMIT');$tx=false;
            return self::result('rehearsed','qa_rollback',['restored_sha'=>$j['before_sha']]);
        }catch(Throwable $e){if($tx)$this->db->exec('ROLLBACK');return self::result('blocked','transaction_failed');}
    }
}
