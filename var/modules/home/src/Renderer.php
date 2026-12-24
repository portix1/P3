<?php
declare(strict_types=1);
namespace PortixModule\Home;

final class Renderer
{
    public static function e(string $value): string { return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    public static function excerpt(string $value,int $limit=190): string
    {
        $value=preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is','',$value)??'';
        $value=html_entity_decode(strip_tags(preg_replace('~</(?:p|h[1-6]|li|div)>|<br\s*/?>~i',' ',$value) ?? $value),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $value=trim(preg_replace('/\s+/u',' ',$value)??'');
        if (mb_strlen($value)<=$limit) { return $value; }
        $cut=mb_substr($value,0,$limit); $last=mb_strrpos($cut,' ');
        return ($last!==false ? mb_substr($cut,0,$last) : $cut).'…';
    }
    /** A theme may ask for larger pictures in theme.json ("features"). Other themes keep the small thumbnails. */
    public static function themeSupports(string $root,string $theme,string $feature): bool
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/D',$theme)!==1) { return false; }
        $file=$root.'/var/templates/'.$theme.'/theme.json';
        if (!is_file($file) || filesize($file)>131072) { return false; }
        $data=json_decode((string)file_get_contents($file),true);
        return is_array($data) && is_array($data['features']??null) && in_array($feature,$data['features'],true);
    }

    private static function direct(array $section,string $root,string $title,string $label): string
    {
        $e=self::e(...); $kind=$section['kind'];
        $html='<section class="home-zone home-kind-'.$e($kind).'" aria-label="'.$e($title!==''?$title:$label).'">';
        if ($kind==='hero') {
            $picture=Image::thumbnail($root,$section['image_path'],1600);
            if ($picture!=='') { $html.='<img class="home-hero-image" src="'.$e($picture).'" alt="'.$e($section['image_alt']).'" decoding="async">'; }
            $html.='<div class="home-hero-copy">';
            if ($title!=='') { $html.='<h2>'.$e($title).'</h2>'; }
            if (trim($section['body'])!=='') { $html.='<p>'.nl2br($e($section['body'])).'</p>'; }
            if ($section['button_url']!=='' && $section['button_label']!=='') { $html.='<a class="home-button" href="'.$e($section['button_url']).'">'.$e($section['button_label']).'</a>'; }
            return $html.'</div></section>';
        }
        if ($title!=='') { $html.='<h2>'.$e($title).'</h2>'; }
        if ($kind==='rubrics') {
            $html.='<div class="home-rubrics">';
            foreach ($section['items'] as $item) {
                $picture=Image::thumbnail($root,$item['image'],800);
                $html.='<a class="home-rubric'.($picture!==''?' home-has-image':'').'" href="'.$e($item['url']).'">';
                if ($picture!=='') { $html.=self::image($picture,''); }
                $html.='<span class="home-rubric-copy"><strong>'.$e($item['title']).'</strong>';
                if (trim($item['summary'])!=='') { $html.='<span>'.$e(self::excerpt($item['summary'],110)).'</span>'; }
                $html.='</span></a>';
            }
            return $html.'</div></section>';
        }
        $description=trim($section['body']) ?: trim((string)$section['items'][0]['series_description']);
        if ($description!=='') { $html.='<p class="home-series-intro">'.$e($description).'</p>'; }
        $html.='<ol class="home-series-parts">';
        foreach ($section['items'] as $item) { $html.='<li><a href="'.$e($item['url']).'">'.$e($item['title']).'</a></li>'; }
        return $html.'</ol></section>';
    }

    /** Zone fournie par un module : des données en texte brut, échappées ici. */
    private static function module(array $section,string $root,int $imageSize): string
    {
        $e=self::e(...);
        $title=$section['title'] ?: (string)$section['label'];
        $layout=(string)$section['layout'];
        $html='<section class="home-zone home-layout-'.$e($layout).' home-kind-module" aria-label="'.$e($title).'"><h2>'.$e($title).'</h2><div class="home-items">';
        foreach ($section['items'] as $item) {
            $image=$layout==='text' ? '' : Image::thumbnail($root,(string)($item['image']??''),$imageSize);
            $url=(string)($item['url']??'');
            $html.='<article class="home-item'.($image!==''?' home-has-image':'').'">';
            if ($image!=='') { $html.='<a class="home-thumbnail" href="'.$e($url).'" aria-label="'.$e((string)$item['title']).'">'.self::image($image,'').'</a>'; }
            $html.='<div class="home-item-copy"><h3><a href="'.$e($url).'">'.$e((string)$item['title']).'</a></h3>';
            if (($item['meta']??'')!=='') { $html.='<p class="home-meta">'.$e((string)$item['meta']).'</p>'; }
            if (($item['badge']??'')!=='') { $html.='<p class="home-badge"><strong>'.$e((string)$item['badge']).'</strong></p>'; }
            $text=self::excerpt(htmlspecialchars((string)($item['summary']??''),ENT_NOQUOTES|ENT_SUBSTITUTE,'UTF-8'));
            if ($text!=='') { $html.='<p>'.$e($text).'</p>'; }
            $html.='</div></article>';
        }
        $html.='</div>';
        $more=$section['more']??null;
        if (is_array($more)) { $html.='<a class="home-category-link" href="'.$e((string)$more['url']).'">'.$e((string)$more['label']).' →</a>'; }
        return $html.'</section>';
    }

    public static function render(array $sections,string $root,array $labels,array $categories,int $imageSize=256): array
    {
        $html=''; $slots=[]; $e=self::e(...);
        $categoryMap=array_column($categories,null,'id');
        foreach ($sections as $section) {
            $sid=(int)$section['id']; $layout=$section['layout'];
            $title=$section['title'] ?: ($section['kind']==='latest'?($labels['home_latest']??'Derniers articles'):($categoryMap[$section['category_id']]['name']??''));
            if (in_array($section['kind'],HomeRepository::DIRECT_KINDS,true)) {
                if ($section['kind']==='series') { $title=$section['title'] ?: (string)$section['items'][0]['series_title']; }
                if ($section['kind']==='rubrics' || $section['kind']==='hero') { $title=$section['title']; }
                $html.=self::direct($section,$root,$title,(string)($labels['home_'.$section['kind']]??'')); continue;
            }
            if (HomeRepository::modulePrefix((string)$section['kind'])!==null) {
                $html.=self::module($section,$root,$imageSize); continue;
            }
            $html.='<section class="home-zone home-layout-'.$layout.' home-kind-'.$e($section['kind']).'" aria-label="'.$e($title).'">';
            if ($title!=='') { $html.='<h2>'.$e($title).'</h2>'; }
            $categoryImage=Image::thumbnail($root,$section['image_path'],$imageSize);
            if ($section['kind']==='text') {
                $html.='<div class="home-free-text">';
                if ($categoryImage!=='') { $html.='<span class="home-thumbnail">'.self::image($categoryImage,$section['image_alt']).'</span>'; }
                $html.=nl2br($e($section['body'])).'</div></section>'; continue;
            }
            if ($section['kind']==='affiliation') {
                $disclosure=\PortixSettings::read('affiliation',['disclosure'=>$labels['home_disclosure']]);
                $html.='<p class="home-disclosure">'.$e((string)$disclosure['disclosure']).'</p>';
            }
            $html.='<div class="home-items">';
            foreach ($section['items'] as $i=>$item) {
                $slot=$sid.'-'.$i;
                $track=in_array($section['kind'],['articles','latest'],true);
                if ($track) { $slots[$slot]=[$sid,(int)$item['id'],$i+1]; }
                $image='';
                if ($layout!=='text') {
                    $image=$layout==='category' && $i===0 && $categoryImage!=='' ? $categoryImage : Image::thumbnail($root,(string)($item['image']??''),$imageSize);
                    if ($image==='' && $i===0) { $image=$categoryImage; }
                }
                $attr=$track?' data-home-slot="'.$slot.'"':'';
                $external=$section['kind']==='affiliation'?' target="_blank" rel="sponsored nofollow noopener"':'';
                $html.='<article class="home-item'.($image!==''?' home-has-image':'').'"'.$attr.'>';
                if ($image!=='') { $html.='<a class="home-thumbnail" href="'.$e($item['url']).'" aria-label="'.$e($item['title']).'"'.$external.'>'.self::image($image,$image===$categoryImage?$section['image_alt']:'').'</a>'; }
                $html.='<div class="home-item-copy"><h3><a href="'.$e($item['url']).'"'.$external.'>'.$e($item['title']).'</a></h3>';
                $text=trim((string)($item['summary']??'')) ?: (string)($item['body']??'');
                $html.='<p>'.$e(self::excerpt($text)).'</p>';
                if (!empty($item['series'])) { $html.='<p class="home-series">'.$e($item['series']);
                    if (!empty($item['series_url'])) { $html.=' · <a href="'.$e($item['series_url']).'">'.$e($labels['home_series_start']).'</a>'; }
                    $html.='</p>';
                }
                if ($section['kind']==='affiliation') { foreach ($item['offers'] as $offer) {
                    $html.='<a class="home-offer" href="'.$e($offer['url']).'"'.$external.'>'.$e($offer['button_label']?:$offer['partner_name']).'</a> ';
                } }
                $html.='</div></article>';
            }
            $html.='</div>';
            if ($section['kind']==='articles' && isset($categoryMap[$section['category_id']])) {
                $html.='<a class="home-category-link" href="articles-categorie-'.$e(rawurlencode($categoryMap[$section['category_id']]['slug'])).'.html">'.$e($labels['home_all']).' →</a>';
            }
            $html.='</section>';
        }
        return [$html,$slots];
    }
    /** Phone screens (same breakpoint as the home grid): thumbnails are left out when the site asks for it.
     *  Lazy images that are not rendered are not downloaded by browsers, which keeps phone pages light. */
    public static function phoneCss(bool $hideImages): string
    {
        return $hideImages ? '@media(max-width:640px){.p3-home .home-thumbnail{display:none}}' : '';
    }
    private static function image(string $path,string $alt): string
    {
        return '<img src="'.self::e($path).'" alt="'.self::e($alt).'" loading="lazy" decoding="async">';
    }
}
