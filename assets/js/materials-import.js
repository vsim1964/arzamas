(() => {
    const picker = document.getElementById('materials_json');
    const count = document.getElementById('materials_file_count');
    const status = document.getElementById('materials_file_status');
    if (!picker || !count || !status) return;
    const update = () => {
        const files = Array.from(picker.files);
        count.value = String(files.length);
        let error = '';
        if (files.length > 10) error = 'Выберите не более 10 файлов.';
        else if (files.some(file => file.size > 4 * 1024 * 1024)) error = 'Один из файлов превышает 4 МиБ.';
        else if (files.reduce((sum, file) => sum + file.size, 0) > 8 * 1024 * 1024) error = 'Общий размер пакета превышает 8 МиБ.';
        picker.setCustomValidity(error);
        status.textContent = error || (files.length ? 'Выбрано файлов: ' + files.length + '. ' + files.map(file => file.name).join(', ') : 'Выберите один или несколько файлов.');
    };
    picker.addEventListener('change', update);
    picker.form.addEventListener('submit', update);
    update();
})();
