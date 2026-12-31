<?php
declare(strict_types=1);

// Store an immutable, portable raster and alternative text in the existing MEDIUMTEXT value.
// No filesystem paths, remote URLs or SVG are accepted as stored values.
function field_image_decode(string $value): ?array
{
    if(strlen($value)>1505000){return null;}
    $v=json_decode($value,true,4);
    if(!is_array($v)||count($v)!==2||!is_string($v['src']??null)||!is_string($v['alt']??null)
        ||preg_match('/\A[^\x00-\x1f\x7f]{0,255}\z/uD',$v['alt'])!==1
        ||!preg_match('~\Adata:image/(jpeg|png|webp|gif);base64,~D',$v['src'])){return null;}
    $src=rich_image($v['src']);
    if($src===null||$src!==$v['src']){return null;}
    return ['src'=>$src,'alt'=>$v['alt']];
}
function render_field_image(string $value): void
{
    $image=field_image_decode($value);
    if($image){echo '<img class="custom-field-image" loading="lazy" src="'.e($image['src']).'" alt="'.e($image['alt']).'">';}
}
function render_field_image_editor(array $field,string $value,string $name): void
{
    $image=field_image_decode($value);$id=(int)$field['id'];
    ?>
    <div class="field-image-editor" data-field-image data-upload="<?= e(url('admin/rich-image.php')) ?>">
    <input type="hidden" name="<?= e($name) ?>" data-image-value value="<?= e($image?$value:'') ?>">
    <img data-image-preview class="image-preview" <?= $image?'src="'.e($image['src']).'"':'hidden' ?> alt="<?= e($image['alt']??'') ?>">
    <input type="file" id="custom_<?= $id ?>" data-image-file accept="image/jpeg,image/png,image/webp,image/gif">
    <label class="checkbox-label"><input type="checkbox" data-image-original> Загрузить без оптимизации (оригинал)</label>
    <input type="url" data-image-url placeholder="https://… (адрес изображения)" aria-label="Адрес изображения">
    <div class="form-actions"><button type="button" class="secondary" data-image-download>Загрузить по ссылке</button>
    <button type="button" class="secondary" data-image-copy>Выбрать из изображений этого материала</button>
    <button type="button" class="secondary" data-image-optimize>Оптимизировать текущее изображение</button>
    <button type="button" class="secondary" data-image-remove>Очистить поле</button></div>
    <label>Альтернативный текст <input type="text" data-image-alt maxlength="255" value="<?= e($image['alt']??'') ?>"></label>
    <small data-image-message role="status">JPEG, PNG, WebP, GIF; после оптимизации до 1 МБ и 3000 пикселей. Файл хранится вместе с полем.</small>
    <noscript><p>Для загрузки или изменения изображения включите JavaScript.</p></noscript>
    </div>
    <?php
}
