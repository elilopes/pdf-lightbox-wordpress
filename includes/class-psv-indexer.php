<?php
if (!defined('ABSPATH')) exit;
class PSV_Indexer {
 private static $instance;
 public static function instance(){return self::$instance?:self::$instance=new self();}
 private function __construct(){
  add_action('add_attachment',[$this,'maybe_queue']); add_action('edit_attachment',[$this,'maybe_queue']); add_action('psv_index_attachment_event',[$this,'index_one']);
  add_action('delete_attachment',[$this,'cleanup']);
  add_action('wp_ajax_psv_index_batch',[$this,'ajax_batch']); add_action('wp_ajax_psv_index_status',[$this,'ajax_status']);
  add_action('pre_get_posts',[$this,'include_pdfs']); add_filter('posts_where',[$this,'pdf_mime_where'],20,2);
 }
 private function is_pdf($id){return get_post_mime_type($id)==='application/pdf';}
 public function maybe_queue($id){if(!$this->is_pdf($id)||!get_option('psv_pdf_index_enabled',1))return; if(!wp_next_scheduled('psv_index_attachment_event',[$id]))wp_schedule_single_event(time()+15,'psv_index_attachment_event',[$id]);}
 private function file_path($id){$p=get_attached_file($id); if(!$p||!is_file($p))return ''; $real=realpath($p); $uploads=realpath(wp_upload_dir()['basedir']); if(!$real||!$uploads||strpos($real,$uploads)!==0)return '';return $real;}
 public function index_one($id){
  if(!$this->is_pdf($id))return ['status'=>'skip','reason'=>'not_pdf'];
  $path=$this->file_path($id); if(!$path){update_post_meta($id,'_psv_pdf_index_status','error');return ['status'=>'error','reason'=>'file_unavailable'];}
  $hash=hash_file('sha256',$path); if(get_post_meta($id,'_psv_pdf_hash',true)===$hash&&get_post_meta($id,'_psv_pdf_index_status',true)==='indexed')return ['status'=>'unchanged'];
  $owned=get_post_meta($id,'_psv_pdf_index_owned',true); $old=get_post_field('post_content',$id);
  if(!$owned && trim((string)$old)!==''){update_post_meta($id,'_psv_pdf_index_status','skipped_existing_content');return ['status'=>'skip','reason'=>'content_not_empty'];}
  update_post_meta($id,'_psv_pdf_index_status','processing');
  $bin=$this->pdftotext_path(); if(!$bin){update_post_meta($id,'_psv_pdf_index_status','missing_extractor');return ['status'=>'error','reason'=>'pdftotext_missing'];}
  $text=$this->extract($bin,$path); if($text===false){update_post_meta($id,'_psv_pdf_index_status','error');return ['status'=>'error','reason'=>'extract_failed'];}
  $text=trim(preg_replace('/\x00/','',$text)); if(!$text){update_post_meta($id,'_psv_pdf_index_status','no_text');update_post_meta($id,'_psv_pdf_hash',$hash);return ['status'=>'no_text'];}
  wp_update_post(['ID'=>$id,'post_content'=>$text]); update_post_meta($id,'_psv_pdf_hash',$hash);update_post_meta($id,'_psv_pdf_indexed_at',current_time('mysql'));update_post_meta($id,'_psv_pdf_index_status','indexed');update_post_meta($id,'_psv_pdf_index_owned',1);update_post_meta($id,'_psv_pdf_extractor','pdftotext');
  $pages=$this->page_count($bin,$path);if($pages!==null)update_post_meta($id,'_psv_pdf_page_count',$pages);return ['status'=>'indexed'];
 }
 private function pdftotext_path(){ $candidates=['pdftotext']; if(defined('PSV_PDFTOTEXT_PATH'))$candidates[]=PSV_PDFTOTEXT_PATH; foreach($candidates as $c){if($c==='pdftotext'&&function_exists('exec')){ $out=[];$rc=1;@exec('command -v pdftotext 2>/dev/null',$out,$rc);if(!$rc&&isset($out[0])&&is_executable($out[0]))return $out[0];}elseif(is_file($c)&&is_executable($c))return $c;}return ''; }
 private function extract($bin,$file){if(!function_exists('proc_open'))return false;$cmd=escapeshellarg($bin).' -enc UTF-8 -layout '.escapeshellarg($file).' -';$pipes=[];$p=@proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($p))return false;fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$rc=proc_close($p);return $rc===0?$out:false;}
 private function page_count($bin,$file){$cmd=escapeshellarg($bin).' -f 1 -l 1 '.escapeshellarg($file).' -';return null; /* page count remains optional without a separate parser */}
 public function ajax_batch(){if(!current_user_can('manage_options'))wp_send_json_error(['message'=>'Acesso negado'],403);check_ajax_referer('psv_index_nonce');$offset=absint($_POST['offset']??0);$limit=min(30,max(1,absint($_POST['limit']??10)));$ids=get_posts(['post_type'=>'attachment','post_mime_type'=>'application/pdf','post_status'=>'inherit','fields'=>'ids','numberposts'=>$limit,'offset'=>$offset,'orderby'=>'ID','order'=>'ASC']);$results=[];foreach($ids as $id)$results[]=$this->index_one($id);$total=(int)wp_count_posts('attachment')->inherit; $pdf_total=(int)(new WP_Query(['post_type'=>'attachment','post_mime_type'=>'application/pdf','post_status'=>'inherit','fields'=>'ids','posts_per_page'=>1,'no_found_rows'=>false]))->found_posts;wp_send_json_success(['offset'=>$offset,'processed'=>count($ids),'results'=>$results,'total'=>$pdf_total,'next'=>$offset+count($ids)]);}
 public function ajax_status(){if(!current_user_can('manage_options'))wp_send_json_error([],403);check_ajax_referer('psv_index_nonce');$q=new WP_Query(['post_type'=>'attachment','post_mime_type'=>'application/pdf','post_status'=>'inherit','posts_per_page'=>-1,'fields'=>'ids']);$s=['total'=>count($q->posts),'indexed'=>0,'no_text'=>0,'errors'=>0,'pending'=>0];foreach($q->posts as $id){$v=get_post_meta($id,'_psv_pdf_index_status',true);if($v==='indexed')$s['indexed']++;elseif($v==='no_text')$s['no_text']++;elseif(in_array($v,['error','missing_extractor'],true))$s['errors']++;else $s['pending']++;}wp_send_json_success($s);}
 public function include_pdfs($q){if(is_admin()||!$q->is_main_query()||!$q->is_search()||!get_option('psv_pdf_index_enabled',1))return;$types=(array)$q->get('post_type');if(!$types||$types===['post'])$types=['post','page'];$types[]='attachment';$q->set('post_type',array_unique($types));$q->set('post_status',array_unique(array_merge((array)$q->get('post_status'),['inherit'])));$q->set('psv_pdf_search',1);}
 public function pdf_mime_where($where,$q){global $wpdb;if($q->get('psv_pdf_search'))$where.=" AND ( {$wpdb->posts}.post_type <> 'attachment' OR {$wpdb->posts}.post_mime_type = 'application/pdf' )";return $where;}
 public function cleanup($id){foreach(['_psv_pdf_hash','_psv_pdf_indexed_at','_psv_pdf_index_status','_psv_pdf_page_count','_psv_pdf_extractor','_psv_pdf_index_owned'] as $k)delete_post_meta($id,$k);}
}
