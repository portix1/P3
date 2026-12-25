<?php
declare(strict_types=1);
namespace PortixModule\Articles;

/** Display-only transformations; never writes editorial content. */
final class ReadingView
{
    /**
     * Réponses repliables (1.7.4) : chaque titre du plus haut niveau présent devient une question
     * que l'on ouvre. Le texte enregistré n'est pas modifié.
     */
    private static function fold(\DOMDocument $dom, \DOMElement $root): void
    {
        $level = 7;
        foreach ($root->childNodes as $node) {
            if ($node instanceof \DOMElement && preg_match('/^h([2-6])$/', $node->tagName, $match) === 1) {
                $level = min($level, (int) $match[1]);
            }
        }
        if ($level === 7) { return; }
        $answer = null;
        foreach (iterator_to_array($root->childNodes) as $node) {
            if ($node instanceof \DOMElement && $node->tagName === 'h' . $level && trim($node->textContent) !== '') {
                $details = $dom->createElement('details');
                $details->setAttribute('class', 'p3-fold');
                $root->insertBefore($details, $node);
                $summary = $details->appendChild($dom->createElement('summary'));
                $summary->appendChild($node);
                $answer = $details->appendChild($dom->createElement('div'));
                $answer->setAttribute('class', 'p3-fold-answer');
                continue;
            }
            if ($answer !== null) { $answer->appendChild($node); }
        }
    }

    public static function body(string $html, string $tableLabel): string
    {
        return self::document($html, $tableLabel, false, '')['body'];
    }

    /** @return array{body:string,toc:string} */
    public static function document(string $html, string $tableLabel, bool $tocEnabled, string $tocLabel, string $pageUrl = '', bool $folded = false): array
    {
        $result = ['body'=>$html, 'toc'=>''];
        if (!$tocEnabled && !$folded && stripos($html, '<table') === false) { return $result; }
        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument('1.0', 'UTF-8');
            $dom->loadHTML('<?xml encoding="UTF-8"><div id="p3-reading-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            $root = $dom->getElementById('p3-reading-root');
            if ($root === null) { return $result; }
            $tables = iterator_to_array($dom->getElementsByTagName('table'));
            foreach ($tables as $table) {
                if ($table->parentNode instanceof \DOMElement && $table->parentNode->getAttribute('class') === 'article-table-scroll') { continue; }
                $wrapper = $dom->createElement('div');
                $wrapper->setAttribute('class', 'article-table-scroll');
                $wrapper->setAttribute('role', 'region');
                $wrapper->setAttribute('tabindex', '0');
                $caption = $table->getElementsByTagName('caption')->item(0);
                $wrapper->setAttribute('aria-label', $caption !== null && trim($caption->textContent) !== '' ? trim($caption->textContent) : $tableLabel);
                $table->parentNode->replaceChild($wrapper, $table);
                $wrapper->appendChild($table);
            }
            if ($tocEnabled || $folded) {
                $escape=static fn(string $text): string=>htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $ids=[];
                foreach((new \DOMXPath($dom))->query('//*[@id]') as $node){$id=$node->getAttribute('id');$ids[$id]=($ids[$id]??0)+1;}
                foreach(['p3-series-parts','main-content','p3-reading-toc'] as $id)$ids[$id]=($ids[$id]??0)+1;
                $items='';
                foreach((new \DOMXPath($dom))->query('.//h2 | .//h3 | .//h4 | .//h5 | .//h6', $root) as $heading){
                    $text=trim($heading->textContent);if($text==='')continue;
                    $id=$heading->getAttribute('id');
                    if($id===''||($ids[$id]??0)>1){
                        $base='p3-heading-'.\Portix\Support\Slugger::fromText($text,'section');$id=$base;$suffix=2;
                        while(isset($ids[$id]))$id=$base.'-'.$suffix++;
                        $ids[$id]=1;$heading->setAttribute('id',$id);
                    }
                    $items.='<li class="article-heading-level-'.$heading->tagName.'"><a href="'.$escape($pageUrl).'#'.$escape(rawurlencode($id)).'">'.$escape($text).'</a></li>';
                }
                if($tocEnabled && $items!=='')$result['toc']='<nav class="article-heading-toc" aria-label="'.$escape($tocLabel).'"><details id="p3-reading-toc"><summary>'.$escape($tocLabel).'</summary><ol>'.$items.'</ol></details></nav>';
            }
            if ($folded) { self::fold($dom, $root); }
            $output = '';
            foreach ($root->childNodes as $child) { $output .= $dom->saveHTML($child); }
            $result['body']=$output;
            return $result;
        } finally {
            libxml_clear_errors(); libxml_use_internal_errors($previous);
        }
    }
}
