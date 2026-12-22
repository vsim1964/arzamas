(() => {
    const picker = document.getElementById('materials_json');
    const count = document.getElementById('materials_file_count');
    const status = document.getElementById('materials_file_status');
    if (!picker || !count || !status) return;
    const update = () => {
        const files = Array.from(picker.files);
        count.value = String(files.length);
        let error = '';
        if (files.some(file => /\.zip$/i.test(file.name))) {
            if (files.length !== 1) error = 'ZIP загружается отдельно.';
            else if (files[0].size > 49 * 1024 * 1024) error = 'ZIP превышает 49 МиБ.';
        }
        else if (files.length > 10) error = 'Выберите не более 10 файлов.';
        else if (files.some(file => file.size > 16 * 1024 * 1024)) error = 'Один из файлов превышает 16 МиБ.';
        else if (files.reduce((sum, file) => sum + file.size, 0) > 32 * 1024 * 1024) error = 'Общий размер пакета превышает 32 МиБ.';
        picker.setCustomValidity(error);
        status.textContent = error || (files.length ? 'Выбрано файлов: ' + files.length + '. ' + files.map(file => file.name).join(', ') : 'Выберите один или несколько файлов.');
    };
    picker.addEventListener('change', update);
    picker.form.addEventListener('submit', update);
    update();
})();
