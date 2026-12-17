<?php
declare(strict_types=1);
?><div data-taxonomy-map><a href="<?= e(url('taxonomy.php')) ?>" data-taxonomy-map-open aria-haspopup="dialog">Карта сайта</a>
    <dialog class="taxonomy-map-dialog" aria-label="Карта сайта"><div class="taxonomy-map-heading"><h2>Карта сайта</h2><form method="dialog"><button aria-label="Закрыть">×</button></form></div><div class="taxonomy-map-columns">
    <?php foreach($vocabs as $v): ?><section><h3><a href="<?= e(url('vocabulary.php?id='.$v['id'])) ?>"><?= e($v['label']) ?></a></h3>
    <?php $children=[];$seen=[];foreach($v['terms'] as $t){$children[(int)($t['parent_id']??0)][]=$t;}
    $branch=static function(int $parent,int $depth=0) use(&$branch,&$seen,$children): void{
        if($depth>30||empty($children[$parent])){return;}
        echo '<ul>';
        foreach($children[$parent] as $t){
            $id=(int)$t['id'];if(isset($seen[$id])){continue;}$seen[$id]=true;
            echo '<li><a href="'.e(url('term.php?id='.$id)).'">'.e($t['label']).'</a>';
            $branch($id,$depth+1);echo '</li>';
        }
        echo '</ul>';
    };$branch(0); ?></section><?php endforeach; ?>
    </div></dialog></div>