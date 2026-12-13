(() => {
    const form = document.querySelector('#upload-form');
    const modal = form.querySelector('#upload-modal');
    const fileInput = form.elements.video;
    const preview = form.querySelector('#local-preview');
    const dropzone = form.querySelector('#dropzone');
    const error = form.querySelector('#upload-error');
    const pickerError = form.querySelector('#pick-error');
    const tabs = Array.from(form.querySelectorAll('.tabs button'));
    const previous = form.querySelector('#prev');
    const next = form.querySelector('#next');
    const submit = form.querySelector('[type=submit]');
    const progress = form.querySelector('progress');
    const label = form.querySelector('.progress-label');
    let step = 0;
    let uploading = false;

    function show(index) {
        step = index;
        tabs.forEach((tab, i) => {
            document.getElementById(tab.getAttribute('aria-controls')).hidden = i !== index;
            if (i === index) tab.setAttribute('aria-current', 'step');
            else tab.removeAttribute('aria-current');
        });
        previous.disabled = index === 0;
        next.hidden = index === tabs.length - 1;
        submit.hidden = !next.hidden;
    }

    function warn(message) {
        error.hidden = !message;
        error.textContent = message;
        if (message) error.scrollIntoView({block: 'center'});
    }

    function pick() {
        pickerError.textContent = '';
        modal.showModal();
    }
    form.querySelector('[data-close]').onclick = () => modal.close();
    form.querySelector('#change-video').onclick = pick;
    form.querySelector('[data-pick]').onclick = () => fileInput.click();

    function select(file) {
        if (!file) return;
        if (!/\.(mp4|webm|mov)$/i.test(file.name) || !file.size || file.size > Number(form.dataset.video)) {
            fileInput.value = '';
            pickerError.textContent = 'Choose a valid MP4, WebM or MOV. ' + form.dataset.limit;
            preview.hidden = true;
            form.querySelector('#file-name').textContent = 'Choose a video';
            form.querySelector('#file-size').textContent = form.dataset.limit;
            return;
        }

        const transfer = new DataTransfer();
        transfer.items.add(file);
        fileInput.files = transfer.files;
        if (preview.src) URL.revokeObjectURL(preview.src);
        preview.hidden = false;
        preview.src = URL.createObjectURL(file);
        preview.onerror = () => { preview.hidden = true; };
        form.querySelector('#file-name').textContent = file.name;
        form.querySelector('#file-size').textContent = (file.size / 1048576).toFixed(2) + ' MB';
        form.querySelector('#change-video').textContent = 'Change file';
        if (!form.elements.title.value) form.elements.title.value = file.name.replace(/\.[^.]+$/, '').replace(/_+/g, ' ').trim().slice(0, 150);
        modal.close();
        warn('');
    }

    fileInput.onchange = () => select(fileInput.files[0]);
    dropzone.ondragover = event => {
        event.preventDefault();
        dropzone.classList.add('dragging');
    };
    dropzone.ondragleave = () => dropzone.classList.remove('dragging');
    dropzone.ondrop = event => {
        event.preventDefault();
        dropzone.classList.remove('dragging');
        select(event.dataTransfer.files[0]);
    };

    function describe() {
        form.querySelector('#audience').textContent = {
            private: 'Only you can watch this video.',
            unlisted: 'Anyone with the link can watch. This video stays out of search and channel listings.',
            public: 'Anyone can find and watch this video.',
        }[form.elements.visibility.value];
    }
    describe();
    form.elements.visibility.onchange = describe;

    function checkPage(index) {
        const panel = document.getElementById(tabs[index].getAttribute('aria-controls'));
        const invalid = panel.querySelector(':invalid');
        if (invalid) {
            show(index);
            invalid.reportValidity();
            return false;
        }
        return true;
    }
    tabs.forEach((tab, index) => tab.onclick = () => show(index));
    previous.onclick = () => show(step - 1);
    next.onclick = () => { if (checkPage(step)) show(step + 1); };

    form.noValidate = true;
    form.onsubmit = event => {
        event.preventDefault();
        if (uploading) return;
        if (!fileInput.files.length) return pick();
        if (step < tabs.length - 1) return next.click();
        if (!tabs.every((_, index) => checkPage(index))) return;

        const thumbnailSize = form.elements.thumbnail.files[0]?.size || 0;
        const total = Number(form.dataset.total);
        if (thumbnailSize > Number(form.dataset.image) ||
            (total && fileInput.files[0].size + thumbnailSize + 16384 >= total)) {
            warn(form.dataset.limit);
            return;
        }
        warn('');
        const data = new FormData(form);
        const xhr = new XMLHttpRequest();
        xhr.open('POST', form.action);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.responseType = 'json';
        xhr.upload.onprogress = e => {
            if (!e.lengthComputable) return;
            progress.value = Math.floor(e.loaded / e.total * 100);
            label.textContent = progress.value === 100 ? 'Processing video…' : 'Uploading · ' + progress.value + '%';
        };
        function failed(message) {
            uploading = false;
            form.removeAttribute('aria-busy');
            for (const item of form.elements) item.disabled = false;
            show(step);
            progress.value = 0;
            label.textContent = 'Ready to retry';
            warn(message);
        }
        xhr.onload = () => {
            if (xhr.status === 201 && xhr.response?.url) return location.assign(xhr.response.url);
            if (xhr.status === 413) return failed(form.dataset.limit);
            if ([401,419].includes(xhr.status)) return failed('Your session expired. Log in again, then retry.');
            const errors = xhr.response?.errors || {};
            if (errors.title || errors.description) show(0);
            if (errors.category || errors.tags || errors.thumbnail) show(1);
            failed(Object.values(errors).flat().join(' ') || xhr.response?.message || 'Upload failed. Please try again.');
        };
        xhr.onerror = () => failed('Upload interrupted. Check your connection and retry.');
        uploading = true;
        preview.pause();
        form.setAttribute('aria-busy', 'true');
        for (const item of form.elements) item.disabled = true;
        xhr.send(data);
    };

    show(0);
    pick();
})();
