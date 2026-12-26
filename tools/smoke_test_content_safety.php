<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/autoload.php';
require dirname(__DIR__).'/includes/class/settings.class.php';
require_once dirname(__DIR__).'/var/modules/articles/src/ArticleRepository.php';
use Portix\Module\ModuleInstaller; use Portix\Repository\ModuleRepository; use Portix\Repository\NewsRepository;
use PortixModule\Articles\ArticleRepository;
use Portix\Infrastructure\Database; use Portix\Infrastructure\Migrator; use Portix\Repository\ContentSafetyRepository;
$tmp=sys_get_temp_dir().'/p3-safety-'.bin2hex(random_bytes(5)); mkdir($tmp); mkdir($tmp.'/var',0777,true); mkdir($tmp.'/var/sys',0777,true);
if(!defined('PORTIX_ROOT')) define('PORTIX_ROOT',$tmp);
try{
 $db=new Database($tmp.'/test.sqlite'); (new Migrator($db))->migrate(); $pdo=$db->connection();
 $pdo->exec("INSERT INTO news(title,slug,created_by,intro,body,status,created_at,updated_at) VALUES('Test','test','admin','','v1','draft','2026-01-01','2026-01-01')");
 $repo=new ContentSafetyRepository($pdo); $row=$pdo->query('SELECT * FROM news WHERE id=1')->fetch(); $repo->captureRevision('news',1,$row,'admin');
 $pdo->exec("UPDATE news SET body='v2' WHERE id=1"); $repo->restoreRevision(1,'admin'); if($pdo->query('SELECT body FROM news WHERE id=1')->fetchColumn()!=='v1') throw new RuntimeException('revision restore');
 $row=$pdo->query('SELECT * FROM news WHERE id=1')->fetch(); $repo->moveToTrash('news',1,'Test',$row,'admin'); $pdo->exec('DELETE FROM news WHERE id=1'); $trash=$repo->trash(); $repo->restoreTrash((int)$trash[0]['id']); if((int)$pdo->query('SELECT COUNT(*) FROM news WHERE id=1')->fetchColumn()!==1) throw new RuntimeException('trash restore');

 // Aller-retour par la corbeille, sur les vraies tables : toutes les colonnes doivent revenir.
 // Les colonnes sont lues dans la base : une colonne ajoutée plus tard et oubliée fait échouer le test.
 $check=static function(bool $ok,string $message): void { if(!$ok) throw new RuntimeException($message); };
 $columns=static fn(string $table): array => array_column($pdo->query('PRAGMA table_info('.$table.')')->fetchAll(),'name');
 $source=dirname(__DIR__).'/var/modules/articles';
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source,FilesystemIterator::SKIP_DOTS)) as $file){ $target=$tmp.'/var/modules/articles'.substr($file->getPathname(),strlen($source)); is_dir(dirname($target))||mkdir(dirname($target),0777,true); copy($file->getPathname(),$target); }
 (new ModuleInstaller($db,new ModuleRepository($pdo),$tmp))->installDirectory($tmp.'/var/modules/articles');
 $articles=new ArticleRepository($pdo);
 $fill=static function(string $table,array $values) use($pdo): int {
  if($table==='articles') $values+=['summary'=>''];
  $pdo->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($values)).') VALUES (:'.implode(',:',array_keys($values)).')')->execute($values);
  return (int)$pdo->lastInsertId();
 };
 $category=$fill('article_categories',['name'=>'Atelier','slug'=>'atelier','position'=>1,'is_visible'=>1]);
 $id=$fill('articles',['category_id'=>$category,'title'=>'Complet','slug'=>'complet','summary'=>'Résumé','body'=>'<p>Corps</p>','status'=>'published','position'=>3,
  'created_by'=>'marc','author_name'=>'Marc','featured_image'=>'var/uploads/une.jpg','share_media'=>'var/uploads/media/son.mp3','published_at'=>'2026-11-01 08:00:00',
  'created_at'=>'2026-10-01 08:00:00','updated_at'=>'2026-12-01 08:00:00','review_note'=>'À revoir','content_updated_at'=>'2026-11-15 08:00:00','publish_at'=>'2099-01-01 08:00:00','kind'=>'page','folded'=>1]);
 $before=$articles->find($id);
 foreach($columns('articles') as $column) $check(($before[$column]??null)!==null,'colonne articles non remplie par le test : '.$column);
 $trashAndRestore=static function(string $type,int $id,array $row,callable $delete) use($repo): void {
  $repo->moveToTrash($type,$id,(string)$row['title'],$row,'marc'); $delete(); $repo->restoreTrash((int)$repo->trash()[0]['id']);
  if($repo->trash()!==[]) throw new RuntimeException('entrée restée dans la corbeille : '.$type);
 };
 foreach($repo->trash() as $old) $repo->deleteTrashPermanently((int)$old['id']);
 $trashAndRestore('article',$id,$before,fn()=>$articles->deleteArticle($id));
 $check($articles->find($id)===$before,'article récupéré différent de l’original');

 $news=new NewsRepository($pdo);
 $newsId=$news->create('Épinglée','epinglee','marc','Intro','<p>Corps</p>','published','2026-11-01 08:00:00','2026-11-01 08:00:00');
 $news->setPinned($newsId,true);
 $pdo->exec("UPDATE news SET review_note='Note', publish_at='2030-01-01 00:00:00' WHERE id=".$newsId);
 $beforeNews=$news->find($newsId);
 // review_requested_at est remis à zéro à la récupération (vérifié dans smoke_test_confirmation).
 foreach(array_diff($columns('news'),['review_requested_at']) as $column) $check(($beforeNews[$column]??null)!==null,'colonne news non remplie par le test : '.$column);
 $trashAndRestore('news',$newsId,$beforeNews,fn()=>$news->delete($newsId));
 $check($news->find($newsId)===$beforeNews,'actualité épinglée récupérée différente de l’originale');

 // Entrées anciennes, sans les clés récentes.
 $oldArticle=$before; unset($oldArticle['review_note'],$oldArticle['content_updated_at'],$oldArticle['publish_at'],$oldArticle['share_media'],$oldArticle['folded']);
 $trashAndRestore('article',$id,$oldArticle,fn()=>$articles->deleteArticle($id));
 $check($articles->find($id)['title']==='Complet','ancienne entrée article non récupérée');
 $oldNews=$beforeNews; unset($oldNews['is_pinned']);
 $trashAndRestore('news',$newsId,$oldNews,fn()=>$news->delete($newsId));
 $check((int)$news->find($newsId)['is_pinned']===0,'ancienne entrée actualité non récupérée ou épinglée à tort');
 // 1.5.9 : les quatre types, avec tout ce qui les accompagne, en une seule transaction.
 require_once dirname(__DIR__).'/var/modules/affiliation/src/AffiliationRepository.php';
 require_once dirname(__DIR__).'/var/modules/affiliation/src/AffiliationArticleSection.php';
 foreach($repo->trash() as $old) $repo->deleteTrashPermanently((int)$old['id']);
 $articles->editorial(); $editorial=$articles->editorial();
 $a=$fill('articles',['category_id'=>$category,'title'=>'Un','slug'=>'un','body'=>'<p>1</p>','status'=>'published','created_by'=>'marc','created_at'=>'2026-10-01','updated_at'=>'2026-10-01']);
 $b=$fill('articles',['title'=>'Deux','slug'=>'deux','body'=>'<p>2</p>','status'=>'draft','created_by'=>'marc','created_at'=>'2026-10-01','updated_at'=>'2026-10-01']);
 $c=$fill('articles',['title'=>'Trois','slug'=>'trois','body'=>'<p>3</p>','status'=>'published','created_by'=>'marc','created_at'=>'2026-10-01','updated_at'=>'2026-10-01','published_at'=>'2026-10-02']);
 $series=$editorial->saveSeries(null,'Ma série','Desc',true,[$a,$c,$b]);
 $editorial->saveReading($c,true,[$a,$b]); $editorial->saveReading($a,false,[$c]);
 $repo->captureRevision('article',$c,$articles->find($c),'marc');
 $links=new class implements Portix\Module\ArticleTrashParticipant {
  public array $data=[];
  public function snapshot(int $id): array { return $this->data[$id]??[]; }
  public function restore(int $id,array $data): void { $this->data[$id]=$data; }
  public function forget(int $id): void { unset($this->data[$id]); }
 };
 $links->data[$c]=[['product'=>7,'position'=>0]];
 $repo->usingParticipants([$links]);
 $state=static fn() => ['series'=>$editorial->parts($series),'reading'=>[$editorial->reading($a),$editorial->reading($c)]];
 $original=$state(); $originalRow=$articles->find($c);
 $entry=$repo->trashContent('article',$c,'marc',fn()=>$articles->deleteArticle($c));
 $check($articles->find($c)===null && !isset($links->data[$c]),'article et ses liens supprimés');
 $check($repo->revisionsFor('article',$c)===[] && !in_array('article',array_column($repo->revisions(),'content_type'),true),'versions mises de côté');
 $result=$repo->restoreTrash($entry);
 $check($result['id']===$c && $articles->find($c)===$originalRow,'article revenu à l’identique');
 $check($state()===$original,'série, articles liés et sommaire rétablis');
 $check(count($repo->revisionsFor('article',$c))===1 && isset($links->data[$c]),'versions et produits rétablis');

 // Numéro repris et adresse prise.
 $entry=$repo->trashContent('article',$c,'marc',fn()=>$articles->deleteArticle($c));
 $thief=$fill('articles',['title'=>'Trois bis','slug'=>'trois','body'=>'','status'=>'draft','created_by'=>'x','created_at'=>'2026-12-01','updated_at'=>'2026-12-01']);
 $check($thief===$c,'le test attend la réutilisation du numéro');
 $result=$repo->restoreTrash($entry,false);
 $check($result['id']!==$c && $result['slug']==='trois-2' && $result['slugChanged'] && $result['status']==='draft','nouveau numéro, nouvelle adresse, brouillon sans droit de publier');
 $check(count($repo->revisionsFor('article',$result['id']))===1 && $repo->revisionsFor('article',$thief)===[],'les versions suivent le bon article');
 $check(isset($links->data[$result['id']]),'produits rattachés au nouveau numéro');
 $check(in_array($result['id'],array_map('intval',array_column($editorial->parts($series),'id')),true),'série rattachée au nouveau numéro');
 $c=$result['id']; $repo->usingParticipants([]);

 // Série et catégorie (avec son image de partage).
 $parts=$editorial->parts($series);
 $entry=$repo->trashContent('article_series',$series,'marc',fn()=>$editorial->deleteSeries($series));
 $check($editorial->findSeries($series)===null,'série supprimée');
 $repo->restoreTrash($entry);
 $check($editorial->parts($series)===$parts && $editorial->findSeries($series)['description']==='Desc','série et ordre rétablis');
 $pdo->exec("UPDATE article_categories SET description='Texte' WHERE id=$category");
 $categoryBefore=$pdo->query('SELECT * FROM article_categories WHERE id='.$category)->fetch();
 $entry=$repo->trashContent('article_category',$category,'marc',fn()=>$articles->deleteCategory($category));
 $repo->restoreTrash($entry);
 $check($pdo->query('SELECT * FROM article_categories WHERE id='.$category)->fetch()===$categoryBefore,'catégorie revenue à l’identique');
 $check((int)$articles->find($a)['category_id']===$category,'articles replacés dans la catégorie');

 // Une version ne reprend que le contenu ; un brouillon ancien ne retire pas un article du site.
 $old=$articles->find($a); $old['status']='draft'; $old['slug']='ancienne-adresse'; $old['title']='Ancien titre';
 $repo->captureRevision('article',$a,$old,'marc');
 $repo->restoreRevision((int)$repo->revisionsFor('article',$a)[0]['id'],'marc');
 $now=$articles->find($a);
 $check($now['title']==='Ancien titre' && $now['status']==='published' && $now['slug']==='un','seul le contenu revient');

 // Effacement, vidage et purge emportent les versions mises de côté.
 $aside=fn()=>(int)$pdo->query("SELECT COUNT(*) FROM content_revisions WHERE content_type LIKE '%@%'")->fetchColumn();
 $entry=$repo->trashContent('article',$a,'marc',fn()=>$articles->deleteArticle($a)); $check($aside()>0,'versions de côté');
 $repo->deleteTrashPermanently($entry); $check($aside()===0,'effacement définitif');
 $repo->captureRevision('article',$b,$articles->find($b),'marc');
 $first=$repo->trashContent('article',$b,'marc',fn()=>$articles->deleteArticle($b));
 $repo->captureRevision('article',$c,$articles->find($c),'marc');
 $later=$repo->trashContent('article',$c,'marc',fn()=>$articles->deleteArticle($c));
 $check($repo->emptyTrash($first)>=1 && $repo->trashEntry($later)!==null && $repo->trashEntry($first)===null,'vider n’efface que ce qui était là');
 $pdo->exec("UPDATE content_trash SET deleted_at='2020-01-01 00:00:00'"); $check($repo->purgeTrash(30)===1 && $aside()===0,'purge');

 // Une suppression qui échoue ne laisse rien à moitié.
 $count=count($repo->trash());
 try{ $repo->trashContent('news',$newsId,'marc',static function(){ throw new RuntimeException('coupure'); }); }catch(RuntimeException){}
 $check(count($repo->trash())===$count && $news->find($newsId)!==null,'transaction annulée en entier');

 echo "Protection des contenus : OK\n";
} finally {
 $pdo=$db=$repo=$articles=$news=$trashAndRestore=$fill=$columns=null;
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e) $e->isDir()?rmdir($e->getPathname()):unlink($e->getPathname());
 rmdir($tmp);
}
