document.querySelectorAll('.layout-field-element').forEach(tile=>{
  const mode=tile.querySelector('[data-field-mode]');
  tile.addEventListener('change',event=>{
    if(event.target.matches('[data-field-custom], .block-options input[type="hidden"]')){
      mode.value='custom';
    }
  });
});
