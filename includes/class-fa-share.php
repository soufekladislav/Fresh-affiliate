<?php
/** Fresh Affiliate: public-page sharing with the current affiliate attribution. No Community dependency. */
defined('ABSPATH') || exit;

final class Fresh_Affiliate_Share {
    public static function boot(): void {
        add_shortcode('fresh_affiliate_share', [self::class, 'shortcode']);
        add_shortcode('fresh_affiliate_share_button', [self::class, 'shortcode']);
        add_action('wp_enqueue_scripts', [self::class, 'assets']);
        add_action('template_redirect', [self::class, 'landing'], 8);
        add_action('admin_menu', [self::class, 'admin_menu']);
        add_action('admin_post_fa_share_settings', [self::class, 'save_settings']);
        add_action('admin_enqueue_scripts', [self::class, 'admin_assets']);
    }
    public static function settings(): array {
        $saved=get_option('fresh_affiliate_share_settings', []);
        if(!is_array($saved))$saved=[];
        return wp_parse_args($saved,[
            'title'=>'Objevte '.get_bloginfo('name'),
            'description'=>'Připojte se k nám. Inspirace, komunita a zajímavé nabídky na jednom místě.',
            'image_id'=>0,'target_url'=>home_url('/'),
            'message'=>'Mrkni na tento odkaz:',
        ]);
    }
    public static function affiliate_for_user(int $uid) {
        if(!$uid || !class_exists('Fresh_Affiliate_DB'))return false;
        $affiliate=Fresh_Affiliate_DB::get_affiliate_by_user($uid);
        return $affiliate && !empty($affiliate->is_partner) && (string)$affiliate->status==='active' ? $affiliate : false;
    }
    private static function same_site_target(string $url): string {
        $url=trim($url);
        $host=wp_parse_url(home_url('/'),PHP_URL_HOST);
        $scheme=wp_parse_url($url,PHP_URL_SCHEME);
        $path=(string)wp_parse_url($url,PHP_URL_PATH);
        if(!in_array($scheme,['http','https'],true) || wp_parse_url($url,PHP_URL_HOST)!==$host ||
            preg_match('~/(?:wp-admin|wp-json|wp-login\.php|xmlrpc\.php)(?:/|$)~i',$path))return '';
        // No query-string data from current sessions, checkout links or temporary nonce URLs.
        $base=esc_url_raw(strtok($url,'?#'));
        return $base;
    }
    private static function fallback_target(): string {
        $s=self::settings();
        return self::same_site_target((string)$s['target_url']) ?: home_url('/');
    }
    public static function current_target(): string {
        // Private account and checkout routes must never be distributed as if they were public content.
        if((function_exists('is_account_page')&&is_account_page()) ||
            (function_exists('is_checkout')&&is_checkout()) ||
            (function_exists('is_cart')&&is_cart()) ||
            (function_exists('is_wc_endpoint_url')&&is_wc_endpoint_url()))return self::fallback_target();
        if(is_singular()) {
            $p=get_queried_object();
            if($p instanceof WP_Post && $p->post_status==='publish' && !post_password_required($p)) {
                $link=get_permalink($p);
                if($link)return self::same_site_target($link)?:self::fallback_target();
            }
            return self::fallback_target();
        }
        if(is_category()||is_tag()||is_tax()){
            $term=get_queried_object();
            if($term instanceof WP_Term){$url=get_term_link($term);if(!is_wp_error($url))return self::same_site_target($url)?:self::fallback_target();}
        }
        if(is_post_type_archive()){
            $ptype=get_query_var('post_type');if(is_array($ptype))$ptype=reset($ptype);
            if($ptype){$link=get_post_type_archive_link($ptype);if($link)return self::same_site_target($link)?:self::fallback_target();}
        }
        if(is_home()){
            $posts_page=absint(get_option('page_for_posts'));
            if($posts_page){$url=get_permalink($posts_page);if($url)return self::same_site_target($url)?:self::fallback_target();}
        }
        if(is_front_page())return home_url('/');
        return self::fallback_target();
    }
    public static function url_for_user(int $user_id,string $target=''): string {
        $affiliate=self::affiliate_for_user($user_id);
        if(!$affiliate)return '';
        if($target==='')$target=self::current_target();
        $target=self::same_site_target($target);
        if(!$target)return '';
        return add_query_arg('fa_share','1',Fresh_Affiliate_Tracker::referral_url($affiliate,$target));
    }
    private static function plain_excerpt(string $html, int $words=25): string {
        $html=strip_shortcodes($html);
        $html=wp_strip_all_tags($html,true);
        $html=html_entity_decode($html,ENT_QUOTES|ENT_HTML5,'UTF-8');
        $html=preg_replace('/\s+/u',' ',trim($html));
        return wp_trim_words((string)$html,$words,'…');
    }
    private static function elementor_first_image(int $post_id): string {
        $raw=get_post_meta($post_id,'_elementor_data',true);
        if(!is_string($raw)||strlen($raw)>1000000)return '';
        $items=json_decode($raw,true);
        if(!is_array($items))return '';
        $walk=function($nodes)use(&$walk){
            foreach($nodes as $node){
                if(!is_array($node))continue;
                $s=isset($node['settings'])&&is_array($node['settings'])?$node['settings']:[];
                $candidates=[];
                if(($node['widgetType']??'')==='image' && !empty($s['image']['url']))$candidates[]=$s['image']['url'];
                if(!empty($s['background_image']['url']))$candidates[]=$s['background_image']['url'];
                foreach($candidates as $url){if(is_string($url)&&in_array(wp_parse_url($url,PHP_URL_SCHEME),['https','http'],true))return $url;}
                if(!empty($node['elements'])){$found=$walk($node['elements']);if($found)return $found;}
            }
            return '';
        };
        return $walk($items);
    }
    private static function elementor_first_text(int $post_id): string {
        $raw=get_post_meta($post_id,'_elementor_data',true);
        if(!is_string($raw)||strlen($raw)>1000000)return '';
        $items=json_decode($raw,true);
        if(!is_array($items))return '';
        $walk=function($nodes)use(&$walk){
            foreach($nodes as $node){
                if(!is_array($node))continue;
                $s=isset($node['settings'])&&is_array($node['settings'])?$node['settings']:[];
                foreach(['editor','description','text','title'] as $field){
                    if(!empty($s[$field]) && is_string($s[$field])){
                        $value=self::plain_excerpt($s[$field]);
                        if(mb_strlen($value)>25)return $value;
                    }
                }
                if(!empty($node['elements'])){$found=$walk($node['elements']);if($found)return $found;}
            }
            return '';
        };
        return $walk($items);
    }
    private static function default_image(): string {
        $s=self::settings();$id=absint($s['image_id']);
        if($id && wp_attachment_is_image($id)){
            $url=wp_get_attachment_image_url($id,'full');if($url)return (string)$url;
        }
        $logo=absint(get_theme_mod('custom_logo'));
        if($logo){$url=wp_get_attachment_image_url($logo,'full');if($url)return (string)$url;}
        return function_exists('get_site_icon_url')?(string)get_site_icon_url(512):'';
    }
    public static function meta_for_post(int $post_id): array {
        $p=get_post($post_id);
        if(!$p || $p->post_status!=='publish' || post_password_required($p))return self::fallback_meta();
        $title=get_the_title($p);
        $description='';
        if($p->post_type==='product' && function_exists('wc_get_product')){
            $product=wc_get_product($post_id);
            if($product){
                $description=self::plain_excerpt((string)$product->get_short_description());
            }
        }
        if(!$description)$description=self::plain_excerpt((string)$p->post_excerpt);
        if(!$description)$description=self::plain_excerpt((string)$p->post_content);
        if(!$description)$description=self::elementor_first_text($post_id);
        if(!$description){
            $seo=(string)get_post_meta($post_id,'_yoast_wpseo_metadesc',true);
            if($seo)$description=self::plain_excerpt($seo);
        }
        $image_id=get_post_thumbnail_id($post_id);
        if(!$image_id && $p->post_type==='product' && function_exists('wc_get_product')){
            $prod=wc_get_product($post_id);
            if($prod){$gallery=$prod->get_gallery_image_ids();$image_id=$gallery?absint($gallery[0]):0;}
        }
        $image=$image_id?(string)wp_get_attachment_image_url($image_id,'full'):'';
        if(!$image)$image=self::elementor_first_image($post_id);
        if(!$image && preg_match('~<img[^>]+src=["\']([^"\']+)["\']~i',(string)$p->post_content,$m))$image=(string)$m[1];
        $fallback=self::fallback_meta();
        return ['title'=>$title?:$fallback['title'],'description'=>$description?:$fallback['description'],
            'image'=>$image?:$fallback['image']];
    }
    private static function fallback_meta(): array {
        $s=self::settings();
        return ['title'=>(string)$s['title'],'description'=>(string)$s['description'],'image'=>self::default_image()];
    }
    public static function meta_for_target(string $target=''): array {
        if(!$target)$target=self::current_target();
        $target=self::same_site_target($target);
        if(!$target)return self::fallback_meta();
        // url_to_postid handles posts, pages and WooCommerce products on pretty permalinks.
        $post_id=url_to_postid($target);
        if($post_id)return self::meta_for_post((int)$post_id);
        $term=is_category()||is_tag()||is_tax()?get_queried_object():null;
        if($term instanceof WP_Term){
            $fallback=self::fallback_meta();
            $description=self::plain_excerpt((string)$term->description);
            return ['title'=>(string)$term->name,'description'=>$description?:$fallback['description'],'image'=>$fallback['image']];
        }
        return self::fallback_meta();
    }
    // Compatibility method for existing integrations.
    public static function meta(): array {return self::meta_for_target();}
    public static function assets(): void {
        if(is_admin()||!is_user_logged_in())return;
        wp_enqueue_style('fresh-affiliate-share',FRESH_AFFILIATE_URL.'assets/css/share.css',[],FRESH_AFFILIATE_VERSION);
        wp_enqueue_script('fresh-affiliate-share',FRESH_AFFILIATE_URL.'assets/js/share.js',[],FRESH_AFFILIATE_VERSION,true);
    }
    public static function shortcode($atts=[]): string {
        if(!is_user_logged_in())return '';
        $atts=shortcode_atts(['label'=>'Sdílet odkaz','variant'=>'button','show_inactive'=>'yes'],(array)$atts,'fresh_affiliate_share');
        $a=self::affiliate_for_user(get_current_user_id());
        if(!$a && $atts['show_inactive']==='no')return '';
        if(!$a){
            $href=function_exists('wc_get_account_endpoint_url')?wc_get_account_endpoint_url('fresh-affiliate'):home_url('/muj-ucet/');
            return '<a class="fa-share-join" href="'.esc_url($href).'">Zapojit se do referenčního programu</a>';
        }
        $target=self::current_target();$url=self::url_for_user(get_current_user_id(),$target);
        if(!$url)return '';
        $meta=self::meta_for_target($target);
        $options=self::settings();
        $label=sanitize_text_field((string)$atts['label'])?:'Sdílet odkaz';
        $variant=$atts['variant']==='icon'?'icon':'button';
        $id=wp_unique_id('fa-share-');
        $whatsapp=trim($meta['title'].' — '.$meta['description'])."\n".$url;
        $links=[
            ['Facebook','https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($url),'facebook'],
            ['LinkedIn','https://www.linkedin.com/sharing/share-offsite/?url='.rawurlencode($url),'linkedin'],
            ['WhatsApp','https://api.whatsapp.com/send?text='.rawurlencode($whatsapp),'whatsapp'],
        ];
        $icon='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.8 10.5 6.4-4M8.8 13.5l6.4 4"/></svg>';
        $out='<div class="fa-share-widget fa-share-'.esc_attr($variant).'" data-fa-share-widget>';
        $out.='<button type="button" class="fa-share-trigger" aria-label="'.esc_attr($label).'" title="'.esc_attr($label).'" aria-haspopup="dialog" aria-controls="'.esc_attr($id).'">'.$icon.'<span class="fa-share-trigger-label">'.esc_html($label).'</span></button>';
        $out.='<div class="fa-share-backdrop" id="'.esc_attr($id).'" role="dialog" aria-modal="true" aria-label="Sdílet tuto stránku" hidden>';
        $out.='<div class="fa-share-panel"><button type="button" class="fa-share-close" aria-label="Zavřít">&times;</button>';
        $out.='<h2>Sdílet tuto stránku</h2><p>Odkaz vede na právě otevřený článek, produkt nebo stránku a obsahuje tvůj referenční kód.</p>';
        $out.='<div class="fa-share-preview">';
        if($meta['image'])$out.='<img src="'.esc_url($meta['image']).'" loading="lazy" alt="">';
        $out.='<div><strong>'.esc_html($meta['title']).'</strong><span>'.esc_html($meta['description']).'</span></div></div>';
        $out.='<div class="fa-share-url"><input type="text" readonly aria-label="Odkaz s referenčním kódem" value="'.esc_attr($url).'"><button type="button" data-fa-copy>Kopírovat</button></div>';
        $out.='<div class="fa-share-networks">';
        foreach($links as $link)$out.='<a class="fa-share-network fa-share-network-'.esc_attr($link[2]).'" href="'.esc_url($link[1]).'" target="_blank" rel="noopener noreferrer nofollow">'.esc_html($link[0]).'</a>';
        $out.='<button type="button" class="fa-share-network fa-share-network-tiktok" data-fa-tiktok aria-describedby="'.esc_attr($id).'-tiktok-help">TikTok</button></div>';
        $out.='<div class="fa-share-tiktok-help" id="'.esc_attr($id).'-tiktok-help" hidden><p data-fa-tiktok-status role="status" aria-live="polite"></p><a href="https://www.tiktok.com/" target="_blank" rel="noopener noreferrer" data-fa-tiktok-open>Otevřít TikTok ↗</a></div>';
        if(class_exists('ARC_Affiliate_Share')&&method_exists('ARC_Affiliate_Share','enabled')&&ARC_Affiliate_Share::enabled()){
            $vis=ARC_Profile::visibility(get_current_user_id());
            $default=mb_substr((string)$meta['title'].' — '.(string)$meta['description'],0,240);
            $out.='<form class="fa-share-wall" data-fa-share-wall data-fa-ajax="'.esc_url(admin_url('admin-ajax.php')).'"><h3>Sdílet na zdi Adrenaline Live</h3>';
            $out.='<label for="'.esc_attr($id).'-message">Krátký text k příspěvku</label><textarea id="'.esc_attr($id).'-message" name="message" rows="3" maxlength="240">'.esc_textarea($default).'</textarea>';
            $out.='<label for="'.esc_attr($id).'-scope">Komu zobrazit</label><select id="'.esc_attr($id).'-scope" name="visibility">';
            if($vis==='public')$out.='<option value="public">Veřejně</option>';
            if(in_array($vis,['public','network'],true))$out.='<option value="network"'.selected($vis,'network',false).'>Přátelům</option>';
            $out.='<option value="private"'.selected($vis,'private',false).'>Jen já</option></select>';
            $out.='<input type="hidden" name="action" value="arc_affiliate_share">';
            $out.='<input type="hidden" name="_ajax_nonce" value="'.esc_attr(wp_create_nonce('arc_affiliate_share')).'">';
            $out.='<input type="hidden" name="share_target" value="'.esc_attr($target).'">';
            $out.='<input type="hidden" name="share_target_nonce" value="'.esc_attr(wp_create_nonce('fa_share_target_'.md5($target))).'">';
            $meta_blob=base64_encode(wp_json_encode($meta));
            $out.='<input type="hidden" name="share_meta" value="'.esc_attr($meta_blob).'">';
            $out.='<input type="hidden" name="share_meta_nonce" value="'.esc_attr(wp_create_nonce('fa_share_meta_'.md5($target.'|'.$meta_blob))).'">';
            $out.='<button type="submit">Publikovat na zdi</button><p role="status" class="fa-share-status" aria-live="polite"></p></form>';
        }
        $out.='<small>Facebook a LinkedIn si náhled načtou automaticky. Vlastní komentář na sociální síti si můžeš upravit.</small>';
        return $out.'</div></div></div>';
    }
    private static function preview_bot(): bool {
        $agent=(string)($_SERVER['HTTP_USER_AGENT']??'');
        return (bool)preg_match('~facebookexternalhit|Facebot|LinkedInBot|WhatsApp|Twitterbot|Slackbot|TelegramBot|Discordbot|Pinterestbot|SkypeUriPreview|Viber|Applebot~i',$agent);
    }
    public static function landing(): void {
        if(!isset($_GET['fa_share']) || !is_scalar($_GET['fa_share']) || (string)$_GET['fa_share']!=='1' || is_admin() || wp_doing_ajax())return;
        $var=sanitize_key((string)Fresh_Affiliate_DB::settings()['referral_var']);
        $code=isset($_GET[$var])&&is_scalar($_GET[$var])?sanitize_text_field(wp_unslash((string)$_GET[$var])):'';
        $a=$code!==''?Fresh_Affiliate_DB::get_affiliate_by_token($code):false;
        if(!$a || empty($a->is_partner) || (string)$a->status!=='active'){status_header(404);nocache_headers();exit('Odkaz není dostupný.');}
        $target=self::current_target();
        $go=Fresh_Affiliate_Tracker::referral_url($a,$target);
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
        nocache_headers();
        if(!self::preview_bot()){
            // The human lands directly on the original article/product; attribution is captured there.
            wp_safe_redirect($go,302,'Fresh Affiliate Share');exit;
        }
        $meta=self::meta_for_target($target);
        $shared=add_query_arg('fa_share','1',$go);
        status_header(200);header('Content-Type: text/html; charset=UTF-8');header('X-Robots-Tag: noindex, follow');
        $site=get_bloginfo('name');
        echo '<!doctype html><html lang="cs"><head><meta charset="utf-8"><meta name="robots" content="noindex,follow">';
        echo '<title>'.esc_html($meta['title']).'</title><meta name="description" content="'.esc_attr($meta['description']).'">';
        echo '<meta property="og:type" content="website"><meta property="og:site_name" content="'.esc_attr($site).'">';
        echo '<meta property="og:title" content="'.esc_attr($meta['title']).'"><meta property="og:description" content="'.esc_attr($meta['description']).'">';
        echo '<meta property="og:url" content="'.esc_url($shared).'">';
        if($meta['image'])echo '<meta property="og:image" content="'.esc_url($meta['image']).'">';
        echo '<meta name="twitter:card" content="'.($meta['image']?'summary_large_image':'summary').'">';
        echo '<meta name="twitter:title" content="'.esc_attr($meta['title']).'"><meta name="twitter:description" content="'.esc_attr($meta['description']).'">';
        if($meta['image'])echo '<meta name="twitter:image" content="'.esc_url($meta['image']).'">';
        echo '</head><body><p><a href="'.esc_url($go).'">'.esc_html($meta['title']).'</a></p></body></html>';
        exit;
    }
    public static function admin_menu(): void {
        add_submenu_page('fresh-affiliate','Sdílení referenčních odkazů','Sdílení','manage_woocommerce','fresh-affiliate-share',[self::class,'admin_page']);
    }
    public static function admin_assets(string $hook): void {
        if(strpos($hook,'fresh-affiliate-share')===false)return;
        wp_enqueue_media();
    }
    public static function admin_page(): void {
        if(!current_user_can('manage_woocommerce'))return;
        $s=self::settings();$url=absint($s['image_id'])?wp_get_attachment_image_url((int)$s['image_id'],'medium'):'';
        echo '<div class="wrap"><h1>Fresh Affiliate – Sdílení</h1><p>Výchozí metadata se použijí jen tam, kde cílový článek, stránka nebo produkt nemá vlastní titulek, popis či obrázek. Tlačítko lze vložit do libovolné stránky shortcode <code>[fresh_affiliate_share]</code> nebo <code>[fresh_affiliate_share variant="button"]</code>.</p>';
        if(isset($_GET['updated']))echo '<div class="notice notice-success"><p>Nastavení uloženo.</p></div>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="fa_share_settings">';wp_nonce_field('fa_share_settings');
        echo '<table class="form-table"><tbody>';
        foreach(['title'=>'Titulek odkazu','description'=>'Popis pro sociální sítě','message'=>'Výchozí text sdílení'] as $key=>$label) {
            echo '<tr><th scope="row"><label for="fa-share-'.esc_attr($key).'">'.esc_html($label).'</label></th><td>';
            if($key==='description')echo '<textarea class="large-text" id="fa-share-'.esc_attr($key).'" name="'.esc_attr($key).'" rows="3">'.esc_textarea($s[$key]).'</textarea>';
            else echo '<input class="regular-text" id="fa-share-'.esc_attr($key).'" name="'.esc_attr($key).'" value="'.esc_attr($s[$key]).'" maxlength="'.($key==='title'?'100':'240').'">';
            echo '</td></tr>';
        }
        echo '<tr><th scope="row"><label for="fa-share-target">Náhradní cíl pro nepřístupné stránky</label></th><td><input class="regular-text" type="url" id="fa-share-target" name="target_url" value="'.esc_attr($s['target_url']).'"><p class="description">Použije se např. na stránkách Můj účet a Pokladna, které nelze veřejně sdílet. Jinak se sdílí aktuální otevřená stránka.</p></td></tr>';
        echo '<tr><th scope="row">Náhledový obrázek (doporučeno 1200 × 630 px)</th><td><input type="hidden" id="fa-share-image-id" name="image_id" value="'.absint($s['image_id']).'"><div id="fa-share-preview">'.($url?'<img src="'.esc_url($url).'" alt="" style="max-width:330px;max-height:175px;display:block;margin-bottom:10px">':'').'</div><button type="button" class="button" id="fa-share-select">Vybrat obrázek</button> <button type="button" class="button" id="fa-share-remove">Odebrat obrázek</button></td></tr>';
        echo '</tbody></table>';submit_button('Uložit nastavení');echo '</form>';
        echo '<script>document.addEventListener("DOMContentLoaded",function(){const b=document.getElementById("fa-share-select"),d=document.getElementById("fa-share-remove"),i=document.getElementById("fa-share-image-id"),p=document.getElementById("fa-share-preview");b.addEventListener("click",function(){const f=wp.media({title:"Obrázek pro sdílení",button:{text:"Použít obrázek"},multiple:false,library:{type:"image"}});f.on("select",function(){const a=f.state().get("selection").first().toJSON();i.value=a.id;p.innerHTML="";const img=document.createElement("img");img.src=a.url;img.alt="";img.style.maxWidth="330px";img.style.maxHeight="175px";p.appendChild(img);});f.open();});d.addEventListener("click",function(){i.value="0";p.textContent="";});});</script></div>';
    }
    public static function save_settings(): void {
        if(!current_user_can('manage_woocommerce'))wp_die('Nemáš oprávnění.');
        check_admin_referer('fa_share_settings');
        $post=wp_unslash($_POST);$previous=self::settings();
        $target=isset($post['target_url'])?esc_url_raw($post['target_url']):home_url('/');
        if(!wp_http_validate_url($target) || wp_parse_url($target,PHP_URL_HOST)!==wp_parse_url(home_url('/'),PHP_URL_HOST))$target=home_url('/');
        $id=isset($post['image_id'])?absint($post['image_id']):0;if($id&&!wp_attachment_is_image($id))$id=0;
        $s=[
            'title'=>mb_substr(sanitize_text_field((string)($post['title']??$previous['title'])),0,100),
            'description'=>mb_substr(sanitize_textarea_field((string)($post['description']??$previous['description'])),0,320),
            'message'=>mb_substr(sanitize_textarea_field((string)($post['message']??$previous['message'])),0,240),
            'image_id'=>$id,
            'target_url'=>$target,
        ];
        update_option('fresh_affiliate_share_settings',$s,false);
        wp_safe_redirect(add_query_arg('updated','1',admin_url('admin.php?page=fresh-affiliate-share')));exit;
    }
}
