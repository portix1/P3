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
  $pdo->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($values)).') VALUES (:'.implode(',:',array_keys($values)).')')->execute($values);
  return (int)$pdo->lastInsertId();
 };
 $category=$fill('article_categories',['name'=>'Atelier','slug'=>'atelier','position'=>1,'is_visible'=>1]);
 $id=$fill('articles',['category_id'=>$category,'title'=>'Complet','slug'=>'complet','summary'=>'Résumé','body'=>'<p>Corps</p>','status'=>'published','position'=>3,
  'created_by'=>'marc','author_name'=>'Marc','featured_image'=>'var/uploads/une.jpg','share_media'=>'var/uploads/media/son.mp3','published_at'=>'2026-11-01 08:00:00',
  'created_at'=>'2026-10-01 08:00:00','updated_at'=>'2026-12-01 08:00:00','review_note'=>'À revoir','content_updated_at'=>'2026-11-15 08:00:00']);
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
 $news->setPinned($newsId,true); $beforeNews=$news->find($newsId);
 foreach($columns('news') as $column) $check(($beforeNews[$column]??null)!==null,'colonne news non remplie par le test : '.$column);
 $trashAndRestore('news',$newsId,$beforeNews,fn()=>$news->delete($newsId));
 $check($news->find($newsId)===$beforeNews,'actualité épinglée récupérée différente de l’originale');

 // Entrées anciennes, sans les clés récentes.
 $oldArticle=$before; unset($oldArticle['review_note'],$oldArticle['content_updated_at'],$oldArticle['share_media']);
 $trashAndRestore('article',$id,$oldArticle,fn()=>$articles->deleteArticle($id));
 $check($articles->find($id)['title']==='Complet','ancienne entrée article non récupérée');
 $oldNews=$beforeNews; unset($oldNews['is_pinned']);
 $trashAndRestore('news',$newsId,$oldNews,fn()=>$news->delete($newsId));
 $check((int)$news->find($newsId)['is_pinned']===0,'ancienne entrée actualité non récupérée ou épinglée à tort');
 echo "Protection des contenus : OK\n";
} finally {
 $pdo=$db=$repo=$articles=$news=$trashAndRestore=$fill=$columns=null;
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e) $e->isDir()?rmdir($e->getPathname()):unlink($e->getPathname());
 rmdir($tmp);
}
