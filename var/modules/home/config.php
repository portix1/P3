<?php
declare(strict_types=1);
if ((require __DIR__.'/boot.php') === false) { return; }
use PortixModule\Home\Renderer;
use PortixModule\Home\Image;
use PortixModule\Home\HomeRepository;

if (!$user->isAdmin()) { http_response_code(403); $template->setSlot('main','./var/admin/templates/access-denied.tpl'); return; }
$homeView=(string)($argument[2]??'');
$homeSettingsPage=\Portix\Configuration\SettingsPage::open('home_settings',$user->pseudo(),dirname(__DIR__,3),$modules,$configuration,$database->connection(),$repositories->modules(),$CONFIG,$_LANG??[]);
if (!in_array($homeView,['','settings','report','edit','new'],true)) { http_response_code(404); $template->setSlot('main','./var/admin/templates/not-found.tpl'); return; }
$e=Renderer::e(...); $t=static fn(string $key):string=>$translator->text($key);
// 1.4.4 : dire clairement si cette composition est réellement l'accueil du site.
$homeIsDefault=in_array(strtolower(trim((string)($CONFIG['defaultpage']??''))),['home','home.html'],true);
$homeStatusNotice=static function() use ($homeIsDefault,$t,$e):string{
    return $homeIsDefault
        ? '<p class="flash-notice" role="status">'.$e($t('home_is_default')).'</p>'
        : '<p class="flash-notice flash-warning" role="status"><strong>'.$e($t('home_not_default_title')).'</strong> '.$e($t('home_not_default')).' <a href="Admin-config.html">'.$e($t('home_not_default_link')).'</a></p>';
};
$message='';
// Sticky re-render target: on a failed single-zone save/delete, redisplay the edit/new form
// (with the submitted values) instead of falling through to the overview list.
$renderView=$homeView; $renderId=0; $stickySection=null;
// Shared by the JSON preview/publish mechanism and the plain "reorder" form submit below:
// validate a whole-composition draft and persist it (position taken from array order).
// Leaves an open transaction on success; the caller decides commit vs rollback.
$applySectionsDraft=static function(array $draft) use ($homeRepository):void {
    if (count($draft)>30) { throw new InvalidArgumentException('home_invalid'); }
    $existing=array_map('intval',array_column($homeRepository->sections(true),'id'));
    $seen=[];
    foreach ($draft as $position=>$zone) {
        if (!is_array($zone)) { throw new InvalidArgumentException('home_invalid'); }
        $zoneId=(int)($zone['id']??0);
        if ($zoneId>0 && (!in_array($zoneId,$existing,true) || isset($seen[$zoneId]))) { throw new InvalidArgumentException('home_invalid'); }
        $seen[$zoneId]=true; $zone['position']=$position*10;
        $homeRepository->save($zone,$zoneId);
    }
    if (array_diff($existing,array_keys($seen))!==[]) { throw new InvalidArgumentException('home_invalid'); }
};
if ($request->method()==='POST') {
    if (!\PortixSecurity::csrfIsValid()) { http_response_code(403); $template->setSlot('main','./var/admin/templates/access-denied.tpl'); return; }
    try {
        if ($homeView==='' && in_array($_POST['home_action']??'', ['preview','publish'],true)) {
            $preview=($_POST['home_action']==='preview');
            header('Content-Type: application/json; charset=UTF-8'); header('Cache-Control: no-store');
            try {
                $draft=json_decode((string)($_POST['sections']??''),true,32,JSON_THROW_ON_ERROR);
                if (!is_array($draft)) { throw new InvalidArgumentException('home_invalid'); }
                $database->connection()->beginTransaction();
                $applySectionsDraft($draft);
                $selection=$homeRepository->selection($homeSettings,time(),true);
                [$rendered]=Renderer::render($selection,$homeRoot,[
                    'home_all'=>$t('home_all'),'home_latest'=>$t('home_latest'),
                    'home_series_start'=>$t('home_series_start'),'home_disclosure'=>$t('home_disclosure')
                ],$homeRepository->categories());
                if ($preview) { $database->connection()->rollBack(); } else { $database->connection()->commit(); }
                $css=(string)file_get_contents(__DIR__.'/assets/public.css').\PortixModule\Home\Renderer::phoneCss($homeSettings['hide_mobile_images']);
                $document='<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font:16px/1.5 system-ui;margin:24px;color:#222;background:#fff}a{color:#245b80}'.$css.'</style></head><body><main class="p3-home"><div class="home-zones">'.($rendered?:'<p>'.$e($t('home_empty')).'</p>').'</div></main></body></html>';
                echo json_encode(['ok'=>true,'html'=>$document],JSON_THROW_ON_ERROR);
            } catch (Throwable $error) {
                if ($database->connection()->inTransaction()) { $database->connection()->rollBack(); }
                http_response_code(422); echo json_encode(['ok'=>false,'error'=>$t('home_error')]);
            }
            exit;
        }
        if ($homeView==='settings') {
            // 1.5.0 : le réglage est mis en attente ; il s'applique à la validation (récapitulatif et mot de passe).
            if ($homeSettingsPage->record($_POST)!==[]) { throw new InvalidArgumentException('home_invalid'); }
            $message=$t('config_pending_saved');
        } elseif ($homeView==='' && ($_POST['home_action']??'')==='reorder') {
            // Plain (non-AJAX) submit from the overview list: reorder and/or enable/disable
            // zones, reusing the same validated, atomic mechanism as preview/publish above.
            $draft=json_decode((string)($_POST['sections']??''),true,32,JSON_THROW_ON_ERROR);
            if (!is_array($draft)) { throw new InvalidArgumentException('home_invalid'); }
            $database->connection()->beginTransaction();
            $applySectionsDraft($draft);
            $database->connection()->commit();
        } elseif ($homeView==='') {
            $action=(string)($_POST['home_action']??'');
            $id=max(0,(int)($_POST['id']??0));
            if ($action==='delete') {
                if (($_POST['confirm_delete']??'')!=='1' || $id<1) { throw new InvalidArgumentException('home_invalid'); }
                $q=$database->connection()->prepare('DELETE FROM home_sections WHERE id=?'); $q->execute([$id]); $homeRepository->clearCache();
            } elseif ($action==='save') {
                $data=$_POST;
                if (isset($_FILES['home_image']) && (int)$_FILES['home_image']['error']!==UPLOAD_ERR_NO_FILE) {
                    if (!\Portix\Media\MediaBridge::active()) { throw new InvalidArgumentException('home_invalid_image'); }
                    if (!in_array(strtolower(pathinfo((string)$_FILES['home_image']['name'],PATHINFO_EXTENSION)),['jpg','jpeg','png','webp'],true)) { throw new InvalidArgumentException('home_invalid_image'); }
                    require_once $homeRoot.'/var/modules/media/src/MediaManager.php';
                    $media=(new \Portix\Media\MediaManager($database->connection(),$homeRoot))->upload($_FILES['home_image'],$user->pseudo());
                    $data['image_path']=$media['public_path'];
                }
                $homeRepository->save($data,$id);
            } else { throw new InvalidArgumentException('home_invalid'); }
        } else { throw new InvalidArgumentException('home_invalid'); }
        if ($homeView!=='settings') { $message=$t('home_saved'); }
    } catch (InvalidArgumentException $error) {
        if ($database->connection()->inTransaction()) { $database->connection()->rollBack(); }
        http_response_code(422); $message=$translator->text($error->getMessage(),$t('home_error'));
        if ($homeView==='' && in_array($_POST['home_action']??'', ['save','delete'],true)) {
            $renderId=max(0,(int)($_POST['id']??0)); $renderView=$renderId>0?'edit':'new';
            $stickySection=[
                'id'=>$renderId,'title'=>(string)($_POST['title']??''),'kind'=>(string)($_POST['kind']??'articles'),
                'layout'=>(string)($_POST['layout']??'feature'),'category_id'=>max(0,(int)($_POST['category_id']??0)),
                'image_path'=>(string)($_POST['image_path']??''),'image_alt'=>(string)($_POST['image_alt']??''),
                'body'=>(string)($_POST['body']??''),'button_label'=>(string)($_POST['button_label']??''),'button_url'=>(string)($_POST['button_url']??''),'series_id'=>max(0,(int)($_POST['series_id']??0)),'item_count'=>max(1,min(6,(int)($_POST['item_count']??2))),
                'descendants'=>isset($_POST['descendants'])?1:0,'weighted'=>isset($_POST['weighted'])?1:0,
                'position'=>max(0,(int)($_POST['position']??0)),'enabled'=>isset($_POST['enabled'])?1:0,
            ];
        }
    } catch (Throwable $error) {
        if ($database->connection()->inTransaction()) { $database->connection()->rollBack(); }
        error_log('Home admin: '.$error->getMessage()); http_response_code(422); $message=$t('home_error');
        if ($homeView==='' && in_array($_POST['home_action']??'', ['save','delete'],true)) {
            $renderId=max(0,(int)($_POST['id']??0)); $renderView=$renderId>0?'edit':'new';
        }
    }
}
$homeView=$renderView;
if ($homeView==='edit') { $zoneId=$renderId>0?$renderId:max(0,(int)($argument[3]??0)); }
if ($homeView==='edit' && $zoneId<1) { http_response_code(404); $template->setSlot('main','./var/admin/templates/not-found.tpl'); return; }

$title=$t(match($homeView){'settings'=>'home_settings','report'=>'home_report','edit'=>'home_admin','new'=>'home_admin',default=>'home_admin'});
// 1.4.3 (recette) : l'aide « Réorganisez vos zones… » ne concerne que la composition, pas les réglages ni les résultats.
$html='<header class="page-heading"><h1 data-admin-icon="house">'.$e($title).'</h1>'.(in_array($homeView,['','edit','new'],true)?'<p>'.$e($t('home_help')).'</p>':'').'</header>';
$html.='<p><a href="home.html" target="_blank" rel="noopener">'.$e($t('home_preview')).'</a></p>';
// 1.5.0 (G4) : les deux pages se renvoient l'une à l'autre (composition dans la Configuration, résultats dans « Suivre le site »).
if ($homeView==='') {
    $html.='<p><a href="Admin-home-report.html">'.$e($t('home_see_results')).'</a></p>';
} elseif ($homeView==='report') {
    $html.='<p><a href="Admin-home.html">'.$e($t('home_compose')).'</a></p>';
}
if ($homeView!=='edit' && $homeView!=='new') {
    $html.='<p role="status">'.$e($message).'</p>';
}
$csrf='<input type="hidden" name="csrf_token" value="'.$e(\PortixSecurity::csrfToken()).'">';
$input=static function(string $label,string $name,string $value,string $type='text',string $extra='')use($e,$t):string {
    return '<label>'.$e($t($label)).'<input type="'.$type.'" name="'.$name.'" value="'.$e($value).'" '.$extra.'></label>';
};
$check=static fn(string $label,string $name,bool $value):string=>'<label><input type="checkbox" name="'.$name.'" value="1"'.($value?' checked':'').'> '.$e($t($label)).'</label>';
$select=static function(string $label,string $name,array $options,string $value)use($e,$t):string {
    $s='<label>'.$e($t($label)).'<select name="'.$name.'">';
    foreach ($options as $key=>$text) { $s.='<option value="'.$e((string)$key).'"'.((string)$key===$value?' selected':'').'>'.$e($text).'</option>'; }
    return $s.'</select></label>';
};
$cats=['0'=>'—']; foreach ($homeRepository->categories() as $cat) { $cats[(string)$cat['id']]=$cat['name']; }

if ($homeView==='settings') {
    $html.='<p>'.$e($t('home_settings_help')).'</p><p>'.$e($t('home_install_help')).'</p><form method="post" action="Admin-home-settings.html" data-p3-draft>'.$csrf.'<input type="hidden" name="home_action" value="settings"><div class="form-grid">';
    $homeShown=$homeSettingsPage->overlay($homeSettings);
    $html.=$input('home_days','days',(string)$homeShown['days'],'number','min="7" max="90" required');
    $html.=$input('home_exploration','exploration',(string)$homeShown['exploration'],'number','min="20" max="100" required');
    $html.=$input('home_refresh','refresh_minutes',(string)$homeShown['refresh_minutes'],'number','min="5" max="1440" required');
    $html.='<input type="hidden" name="tracking" value="0">'.$check('home_tracking','tracking',(bool)$homeShown['tracking']);
    $html.='<input type="hidden" name="hide_mobile_images" value="0">'.$check('home_hide_mobile_images','hide_mobile_images',(bool)$homeShown['hide_mobile_images']).'</div>';
    $html.='<button type="submit" title="'.$e($t('home_save')).'">'.$e($t('home_save')).'</button></form>';
} elseif ($homeView==='report') {
    $rows=(new \PortixModule\Home\Metrics($database->connection(),$homeSettings['secret']))->report();
    $html.='<p>'.$e($t('home_report_help')).'</p>';
    $titles=[];
    if ($homeRepository->installed('articles')) { $titles=$database->connection()->query('SELECT id,title FROM articles')->fetchAll(PDO::FETCH_KEY_PAIR); }
    $sections=array_column($homeRepository->sections(true),'title','id');
    foreach ($rows as $row) { if ((int)$row['section_id']===0) {
        $html.='<p>'.$e($t('home_views')).' : '.(int)$row['visible'].' · '.$e($t('home_converted')).' : '.(int)$row['clicks'].'</p>';
    } }
    $html.='<div class="home-report"><table><thead><tr>';
    foreach (['home_slot','home_visible','home_clicks','home_rate'] as $label) { $html.='<th scope="col">'.$e($t($label)).'</th>'; }
    $html.='</tr></thead><tbody>';
    foreach ($rows as $row) { if ((int)$row['section_id']===0) { continue; }
        $label=($sections[$row['section_id']]??'#'.$row['section_id']).' / '.($titles[$row['article_id']]??'#'.$row['article_id']).' / '.$row['position'];
        $html.='<tr><td>'.$e($label).'</td><td>'.(int)$row['visible'].'</td><td>'.(int)$row['clicks'].'</td><td>'.($row['visible']>0?round(100*$row['clicks']/$row['visible'],1).' %':'—').'</td></tr>';
    }
    $html.='</tbody></table></div>';
    if ($rows===[]) { $html.='<p>'.$e($t('home_no_metrics')).'</p>'; }
} elseif ($homeView==='edit' || $homeView==='new') {
    $isNew=$homeView==='new';
    $sections=$homeRepository->sections(true);
    $section=null;
    if (!$isNew) {
        foreach ($sections as $candidate) { if ((int)$candidate['id']===$zoneId) { $section=$candidate; break; } }
        if ($section===null) { http_response_code(404); $template->setSlot('main','./var/admin/templates/not-found.tpl'); return; }
    }
    if ($section===null) {
        $section=['id'=>0,'title'=>'','kind'=>'articles','layout'=>'feature','category_id'=>0,'image_path'=>'','image_alt'=>'','body'=>'','button_label'=>'','button_url'=>'','series_id'=>0,'item_count'=>2,'descendants'=>1,'weighted'=>1,'position'=>count($sections)*10,'enabled'=>1];
    }
    if ($stickySection!==null) { $section=$stickySection+$section; }
    $id=(int)$section['id'];
    $kindHelp=['articles'=>$t('home_kind_help_articles'),'latest'=>$t('home_kind_help_latest'),'news'=>$t('home_kind_help_news'),'affiliation'=>$t('home_kind_help_affiliation'),'text'=>$t('home_kind_help_text'),'hero'=>$t('home_kind_help_hero'),'rubrics'=>$t('home_kind_help_rubrics'),'series'=>$t('home_kind_help_series')];
    foreach ($homeRepository->moduleSections as $prefix=>$provider) { $kindHelp['module:'.$prefix]=$provider->help(); }
    if (!isset($kindHelp[$section['kind']])) { $kindHelp[$section['kind']]=$t('home_status_module'); }

    $html.='<p><a class="button-quiet" href="Admin-home.html">'.$e($t('home_back')).'</a></p>';
    $html.='<p role="status">'.$e($message).'</p>';
    $html.='<form method="post" action="Admin-home.html" enctype="multipart/form-data" data-home-zone-form>'.$csrf.'<input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="position" value="'.(int)$section['position'].'">';

    $html.='<fieldset class="form-grid"><legend>'.$e($t('home_title_field')).'</legend>';
    $html.=$input('home_title_field','title',$section['title'],'text','maxlength="160"');
    $html.='<label>'.$e($t('home_kind')).'<select name="kind" data-home-kind>';
    $kindNames=['hero'=>$t('home_hero'),'articles'=>$t('home_articles'),'latest'=>$t('home_latest'),'rubrics'=>$t('home_rubrics'),'series'=>$t('home_series'),'news'=>$t('home_news'),'affiliation'=>$t('home_affiliation'),'text'=>$t('home_text')];
    foreach ($homeRepository->moduleSections as $prefix=>$provider) { $kindNames['module:'.$prefix]=$provider->label(); }
    // Zone d'un module désactivé : son type reste dans la liste pour être conservé.
    if (!isset($kindNames[$section['kind']])) { $kindNames[$section['kind']]=(string)HomeRepository::modulePrefix((string)$section['kind']); }
    foreach ($kindNames as $kind=>$name) {
        $html.='<option value="'.$e($kind).'" data-help="'.$e($kindHelp[$kind]).'"'.($kind===$section['kind']?' selected':'').'>'.$e($name).'</option>';
    }
    $html.='</select></label><p class="home-kind-help" data-home-kind-help>'.$e($kindHelp[$section['kind']]).'</p>';
    $html.=$select('home_category','category_id',$cats,(string)$section['category_id']);
    $seriesOptions=['0'=>'—']; foreach ($homeRepository->seriesList() as $entry) { $seriesOptions[(string)$entry['id']]=$entry['title']; }
    $html.=$select('home_series_choice','series_id',$seriesOptions,(string)$section['series_id']);
    $html.=$input('home_count','item_count',(string)$section['item_count'],'number','min="1" max="6" required');
    $html.='</fieldset>';

    $html.='<fieldset class="form-grid"><legend>'.$e($t('home_layout')).'</legend>';
    $html.=$select('home_layout','layout',['feature'=>$t('home_feature'),'category'=>$t('home_category_layout'),'cards'=>$t('home_cards'),'text'=>$t('home_text_layout')],$section['layout']);
    // 1.4.2 : champ image commun du back-office (adresse, import, médiathèque) ;
    // une zone de l'accueil n'accepte que les images du site (vignette générée).
    $html.=$input('home_image','image_path',(string)$section['image_path'],'text','maxlength="500" placeholder="var/uploads/images/image.webp" data-p3-image-field data-p3-image-local="1"');
    $html.=$input('home_alt','image_alt',$section['image_alt'],'text','maxlength="300"');
    $html.='<p>'.$e($t('home_image_help')).'</p>';
    $html.='<label class="form-grid-wide">'.$e($t('home_body')).'<textarea name="body" maxlength="10000" rows="4">'.$e($section['body']).'</textarea></label>';
    $html.=$input('home_button_label','button_label',(string)$section['button_label'],'text','maxlength="60"');
    $html.=$input('home_button_url','button_url',(string)$section['button_url'],'text','maxlength="500" placeholder="articles.html"');
    $html.='</fieldset>';

    $html.='<fieldset class="form-grid"><legend>'.$e($t('home_enabled')).'</legend>';
    foreach (['enabled'=>'home_enabled','descendants'=>'home_descendants','weighted'=>'home_weighted'] as $key=>$label) { $html.=$check($label,$key,(bool)$section[$key]); }
    $html.='</fieldset>';

    $html.='<button name="home_action" value="save" title="'.$e($t('home_save')).'">'.$e($t('home_save')).'</button>';
    $html.='</form>';
    if ($id>0) {
        // A separate form: a "required" confirmation checkbox inside a collapsed <details>
        // must not block the save form above's native validation (precedent: Sécurité → Rollback).
        $html.='<details class="home-delete"><summary>'.$e($t('home_delete')).'</summary><form method="post" action="Admin-home.html">'.$csrf.'<input type="hidden" name="id" value="'.$id.'"><p><label><input type="checkbox" name="confirm_delete" value="1" required> '.$e($t('home_delete_confirm')).'</label></p><button class="button-danger" name="home_action" value="delete">'.$e($t('home_delete_forever')).'</button></form></details>';
    }
    $html.='<script src="var/modules/home/assets/admin.js?v=1.3.2" defer></script><link rel="stylesheet" href="var/modules/home/assets/admin.css?v=1.3.2">';
} else {
    $sections=$homeRepository->sections(true);
    // 1.5.3 : un classement ou des activations en attente de validation s'affichent ici (appliqués le temps de la lecture, puis annulés).
    $pendingOrder=null;
    $pendingStore=($p3TaskStore??null) instanceof \Portix\Configuration\PendingTasks ? $p3TaskStore : new \Portix\Configuration\PendingTasks($database->connection(),(string)realpath('.'));
    foreach ($pendingStore->allForRoute($user->pseudo(),'Admin-home') as $pendingTask) {
        $pendingAction=(string)(((array)$pendingTask['fields'])['home_action']??'');
        if (in_array($pendingAction,['reorder','publish'],true)) { $pendingOrder=(array)$pendingTask['fields']; }
    }
    if ($pendingOrder!==null) {
        try {
            $draftSections=json_decode((string)($pendingOrder['sections']??''),true,32,JSON_THROW_ON_ERROR);
            if (!is_array($draftSections)) { throw new InvalidArgumentException('home_invalid'); }
            $database->connection()->beginTransaction();
            $applySectionsDraft($draftSections);
            $sections=$homeRepository->sections(true);
        } catch (Throwable) {
            $pendingOrder=null;
        } finally {
            if ($database->connection()->inTransaction()) { $database->connection()->rollBack(); }
        }
        if ($pendingOrder===null) { $sections=$homeRepository->sections(true); }
    }
    $shown=array_map('intval',array_column($homeRepository->selection($homeSettings,time(),true),'id'));
    $kindIcon=['hero'=>'images','rubrics'=>'layers','series'=>'file-text','articles'=>'file-text','latest'=>'layers','news'=>'megaphone','affiliation'=>'percent','text'=>'align-left'];
    $kindLabel=['hero'=>$t('home_hero'),'rubrics'=>$t('home_rubrics'),'series'=>$t('home_series'),'articles'=>$t('home_articles'),'latest'=>$t('home_latest'),'news'=>$t('home_news'),'affiliation'=>$t('home_affiliation'),'text'=>$t('home_text')];
    foreach ($sections as $section) {
        $prefix=HomeRepository::modulePrefix((string)$section['kind']);
        if ($prefix===null) { continue; }
        $kindIcon[$section['kind']]='calendar';
        $kindLabel[$section['kind']]=isset($homeRepository->moduleSections[$prefix]) ? $homeRepository->moduleSections[$prefix]->label() : $prefix;
    }
    $html.=$homeStatusNotice();
    if ($pendingOrder!==null) { $html.='<p class="flash-notice" role="status">'.$e($translator->text('home_pending_notice','Ce classement attend votre validation : il n\'est pas encore visible sur le site. Un nouvel envoi le remplace ; pour l\'abandonner, ouvrez le récapitulatif des tâches.')).'</p>'; }
    $html.='<div class="home-order-toolbar"><a class="button" href="Admin-home-new.html" data-admin-icon="plus">'.$e($t('home_add')).'</a></div>';
    $html.='<form method="post" action="Admin-home.html" data-home-order-form>'.$csrf.'<input type="hidden" name="home_action" value="reorder"><input type="hidden" name="sections" data-home-sections-field>';
    if ($sections===[]) {
        $html.='<p class="home-order-empty">'.$e($t('home_order_empty')).'</p>';
    } else {
        $html.='<ul class="home-order-list" data-home-order-list>';
        foreach ($sections as $section) {
            $id=(int)$section['id'];
            $kind=(string)$section['kind'];
            $thumb=Image::thumbnail($homeRoot,(string)$section['image_path']);
            $summary=in_array($kind,['text','hero'],true)
                ? mb_strimwidth(trim((string)$section['body']),0,60,'…')
                : ($kind==='articles'
                    ? (($cats[(string)$section['category_id']]??'—').' · '.(int)$section['item_count'].' '.$t('home_items_short'))
                    : ($kind==='series' ? (array_column($homeRepository->seriesList(),'title','id')[(int)$section['series_id']]??'—')
                        : ((int)$section['item_count'].' '.$t('home_items_short'))));
            $status=$t($homeRepository->status($section,time(),$shown));
            $html.='<li class="home-order-item" draggable="true" data-home-order-item data-home-order-id="'.$id.'">';
            $html.='<div class="home-order-row">';
            $html.='<span class="home-order-handle" data-home-drag title="'.$e($t('home_drag')).'" aria-hidden="true">⋮⋮</span>';
            $html.='<span class="home-kind-badge home-kind-'.$e($kind).'"><span data-admin-icon="'.$e($kindIcon[$kind]).'"></span>'.$e($kindLabel[$kind]).'</span>';
            $html.=$thumb!==''?'<img class="home-order-thumb" src="'.$e($thumb).'" alt="">':'<span class="home-order-thumb home-order-thumb-empty" data-admin-icon="images" aria-hidden="true"></span>';
            $html.='<div class="home-order-copy"><strong>'.$e($section['title']!==''?(string)$section['title']:$summary).'</strong><small>'.$e($summary).' · '.$e($status).'</small></div>';
            $html.='<label class="home-order-enabled"><input type="checkbox" data-home-field="enabled"'.($section['enabled']?' checked':'').'> '.$e($t('home_enabled')).'</label>';
            $html.='<div class="home-order-buttons"><button type="button" data-home-move="up" title="'.$e($t('home_up')).'">'.$e($t('home_up')).'</button><button type="button" data-home-move="down" title="'.$e($t('home_down')).'">'.$e($t('home_down')).'</button></div>';
            $html.='<a class="button button-quiet" href="Admin-home-edit-'.$id.'.html">'.$e($t('ui_edit')).'</a>';
            $html.='</div>';
            foreach (['kind'=>$kind,'layout'=>(string)$section['layout'],'category_id'=>(string)$section['category_id'],'title'=>(string)$section['title'],'image_path'=>(string)$section['image_path'],'image_alt'=>(string)$section['image_alt'],'body'=>(string)$section['body'],'button_label'=>(string)$section['button_label'],'button_url'=>(string)$section['button_url'],'series_id'=>(string)$section['series_id'],'item_count'=>(string)$section['item_count'],'position'=>(string)$section['position']] as $field=>$value) {
                $html.='<input type="hidden" data-home-field="'.$field.'" value="'.$e($value).'">';
            }
            $html.='<input type="hidden" data-home-field="descendants" value="'.($section['descendants']?1:0).'">';
            $html.='<input type="hidden" data-home-field="weighted" value="'.($section['weighted']?1:0).'">';
            $html.='<input type="hidden" data-home-field="id" value="'.$id.'">';
            $html.='</li>';
        }
        $html.='</ul>';
    }
    $html.='<button type="submit" title="'.$e($t('home_order_save')).'">'.$e($t('home_order_save')).'</button></form>';
    $html.='<script src="var/modules/home/assets/admin.js?v=1.3.2" defer></script><link rel="stylesheet" href="var/modules/home/assets/admin.css?v=1.3.2">';
}
$template->set('home_admin_html',\Portix\View\Html::trusted($html));
$template->setSlot('main',__DIR__.'/templates/admin.tpl');
