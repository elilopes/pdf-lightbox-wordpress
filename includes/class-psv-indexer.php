<?php
if (!defined('ABSPATH')) exit;

/** Native WordPress attachment text indexing with scanned-PDF OCR fallback. */
final class PSV_Indexer {
    const STATUS = '_psv_pdf_index_status';
    const HASH = '_psv_pdf_hash';
    const OWNED = '_psv_pdf_index_owned';
    const CRON = 'psv_index_pdf';
    private static $instance;
    private $method = 'pdftotext';
    public static function instance() { if (!self::$instance) self::$instance = new self(); return self::$instance; }
    private function __construct() {
        add_action('add_attachment', array($this,'schedule'));
        add_action('edit_attachment', array($this,'schedule'));
        add_action(self::CRON, array($this,'index'));
        add_action('wp_ajax_psv_index_batch', array($this,'batch'));
        add_filter('posts_search', array($this,'search'), 10, 2);
    }
    public function schedule($id) {
        if (get_post_mime_type($id)==='application/pdf' && !wp_next_scheduled(self::CRON,array((int)$id))) wp_schedule_single_event(time()+15,self::CRON,array((int)$id));
    }
    public function batch() {
        if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Acesso negado.'),403);
        check_ajax_referer('psv_index_batch','nonce');
        $ids=get_posts(array('post_type'=>'attachment','post_status'=>'inherit','post_mime_type'=>'application/pdf','posts_per_page'=>1,'fields'=>'ids','orderby'=>'ID','order'=>'ASC','meta_query'=>array('relation'=>'OR',array('key'=>self::STATUS,'compare'=>'NOT EXISTS'),array('key'=>self::STATUS,'value'=>'pending'))));
        foreach($ids as $id) $this->index($id,true);
        $left=(int)(new WP_Query(array('post_type'=>'attachment','post_status'=>'inherit','post_mime_type'=>'application/pdf','posts_per_page'=>1,'fields'=>'ids','meta_query'=>array('relation'=>'OR',array('key'=>self::STATUS,'compare'=>'NOT EXISTS'),array('key'=>self::STATUS,'value'=>'pending')))))->found_posts;
        wp_send_json_success(array('processed'=>count($ids),'remaining'=>$left,'done'=>!$ids || !$left));
    }
    public function index($id,$force=false) {
        $id=absint($id); if(!$id || get_post_mime_type($id)!=='application/pdf') return new WP_Error('invalid_pdf','Anexo PDF inválido.');
        $file=get_attached_file($id,true); $real=$file?realpath($file):false; $up=wp_upload_dir(); $base=realpath($up['basedir']);
        if(!$real || !$base || strpos($real,trailingslashit($base))!==0 || !is_readable($real)) return new WP_Error('invalid_path','PDF fora de uploads ou sem leitura.');
        $hash=hash_file('sha256',$real);
        if(!$force && get_post_meta($id,self::HASH,true)===$hash && get_post_meta($id,self::STATUS,true)==='indexed') return true;
        $post=get_post($id);
        if($post && trim($post->post_content)!=='' && !get_post_meta($id,self::OWNED,true)) { update_post_meta($id,self::STATUS,'content_preserved'); return new WP_Error('content_preserved','Conteúdo existente preservado.'); }
        update_post_meta($id,self::STATUS,'processing');
        $text=$this->extract($real);
        if(is_wp_error($text)) { update_post_meta($id,self::STATUS,$text->get_error_code()); return $text; }
        $text=trim(preg_replace('/\s+/u',' ',wp_check_invalid_utf8($text)));
        if($text==='') { update_post_meta($id,self::HASH,$hash); update_post_meta($id,self::STATUS,'no_text'); return new WP_Error('no_text','Nenhum texto reconhecido.'); }
        $saved=wp_update_post(array('ID'=>$id,'post_content'=>substr($text,0,5000000)),true);
        if(is_wp_error($saved)) return $saved;
        update_post_meta($id,self::HASH,$hash); update_post_meta($id,'_psv_pdf_indexed_at',current_time('mysql'));
        update_post_meta($id,'_psv_pdf_extractor',$this->method); update_post_meta($id,self::OWNED,1); update_post_meta($id,self::STATUS,'indexed');
        return true;
    }
    private function binary($name) {
        $o=get_option('psv_settings',array()); $key=$name.'_path';
        if(!empty($o[$key]) && is_executable($o[$key])) return $o[$key];
        if(!function_exists('exec')) return false; $out=array(); $code=1;
        @exec('command -v '.escapeshellarg($name).' 2>/dev/null',$out,$code);
        return $code===0 && !empty($out[0])?trim($out[0]):false;
    }
    private function run($args) {
        if(!function_exists('proc_open')) return new WP_Error('missing_proc_open','PHP proc_open está desabilitado.');
        $pipes=array(); $p=@proc_open($args,array(0=>array('pipe','r'),1=>array('pipe','w'),2=>array('pipe','w')),$pipes);
        if(!is_resource($p)) return new WP_Error('process_failed','Não foi possível iniciar o extrator.');
        fclose($pipes[0]); $out=stream_get_contents($pipes[1],5000001); $err=stream_get_contents($pipes[2],8192); fclose($pipes[1]); fclose($pipes[2]);
        $code=proc_close($p); return $code===0?substr((string)$out,0,5000000):new WP_Error('extractor_failed',sanitize_text_field($err));
    }
    private function extract($pdf) {
        $textbin=$this->binary('pdftotext');
        if($textbin) { $t=$this->run(array($textbin,'-enc','UTF-8','-layout',$pdf,'-')); if(!is_wp_error($t) && trim($t)!=='') {$this->method='pdftotext';return $t;} }
        $ppm=$this->binary('pdftoppm'); $ocr=$this->binary('tesseract');
        if(!$ppm || !$ocr) return new WP_Error('missing_extractor','OCR requer Poppler pdftoppm, Tesseract e PHP proc_open.');
        $dir=trailingslashit(get_temp_dir()).'psv-'.wp_generate_password(16,false,false); if(!wp_mkdir_p($dir)) return new WP_Error('temp_error','Falha ao criar pasta temporária.');
        $prefix=trailingslashit($dir).'p';
        $render=$this->run(array($ppm,'-f','1','-l','200','-r','250','-jpeg',$pdf,$prefix));
        if(is_wp_error($render)) {$this->clean($dir);return $render;}
        $images=glob($prefix.'-*.jpg'); if(!$images) {$this->clean($dir);return new WP_Error('ocr_render_failed','Poppler não renderizou as páginas.');}
        sort($images,SORT_NATURAL); $o=get_option('psv_settings',array()); $lang=!empty($o['ocr_languages'])?preg_replace('/[^a-zA-Z0-9_+]/','',$o['ocr_languages']):'por+eng'; $parts=array();
        foreach($images as $image) { $t=$this->run(array($ocr,$image,'stdout','-l',$lang,'--psm','3')); if(!is_wp_error($t) && trim($t)!=='') $parts[]=$t; if(strlen(implode("\n",$parts))>4900000) break; }
        $this->clean($dir); $this->method='tesseract_ocr'; return implode("\n",$parts);
    }
    private function clean($dir) { foreach((array)glob(trailingslashit($dir).'*') as $f) if(is_file($f)) @unlink($f); @rmdir($dir); }
    public function search($search,$query) {
        global $wpdb;
        if(is_admin() || !$query->is_search() || !$query->is_main_query() || empty($query->query_vars['s']) || is_array($query->query_vars['s'])) return $search;
        $term='%'.$wpdb->esc_like($query->query_vars['s']).'%'; $start='('.$wpdb->posts.'.post_title LIKE'; $pos=strpos($search,$start);
        if($pos===false) return $search; $end=strpos($search,')',$pos); if($end===false) return $search;
        $replacement='('.$wpdb->posts.'.post_title LIKE '.$wpdb->prepare('%s',$term).' OR ('.$wpdb->posts.".post_type = 'attachment' AND ".$wpdb->posts.".post_mime_type = 'application/pdf' AND ".$wpdb->posts.'.post_content LIKE '.$wpdb->prepare('%s',$term).'))';
        return substr_replace($search,$replacement,$pos,$end-$pos+1);
    }
}
