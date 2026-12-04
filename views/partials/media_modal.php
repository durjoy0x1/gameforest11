<div class="modal" id="media-modal" hidden data-list-url="<?= e(admin_url('assets/list')) ?>" data-upload-url="<?= e(admin_url('assets/upload')) ?>" data-csrf="<?= e(csrf_token()) ?>">
  <div class="modal-box">
    <div class="modal-head"><b>Choose an image</b><button type="button" class="btn sm ghost" data-modal-close>✕</button></div>
    <div class="modal-up"><input type="file" accept="image/jpeg,image/png,image/webp" id="media-file"> <button type="button" class="btn sm primary" id="media-upload">Upload</button> <small id="media-msg" class="help"></small></div>
    <div class="media-grid" id="media-grid"></div>
  </div>
</div>
