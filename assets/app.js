/* ALEQUIZAO-DRIVE v2 — frontend
 * Renderização 100% via DOM API (textContent) — nada de innerHTML com dados do usuário.
 */
(function () {
    'use strict';

    var state = {
        path: '',
        items: [],
        filter: 'all',
        search: '',
        sort: 'date-desc',
        shareTarget: null
    };

    /* ---------------------------------------------------------- helpers */

    function $(id) { return document.getElementById(id); }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = text;
        return node;
    }

    function api(action, opts) {
        opts = opts || {};
        var url = 'api.php?action=' + encodeURIComponent(action) + (opts.query || '');
        var init = { method: opts.method || 'GET', credentials: 'same-origin', headers: {} };
        if (init.method === 'POST') {
            init.headers['X-CSRF-Token'] = window.DRIVE.csrf || '';
            if (opts.form) init.body = opts.form;
        }
        return fetch(url, init).then(function (r) {
            return r.json().catch(function () {
                return { ok: false, error: 'Resposta inválida do servidor.' };
            });
        });
    }

    function showMessage(msg, success) {
        var box = $('message');
        if (!box) return;
        box.textContent = msg;
        box.className = 'p-3 rounded-lg mb-4 text-sm shadow ' + (success
            ? 'bg-green-100 text-green-800 border border-green-300'
            : 'bg-red-100 text-red-800 border border-red-300');
        clearTimeout(box._t);
        box._t = setTimeout(function () { box.className = 'hidden'; }, 5000);
    }

    function formatDate(ts) {
        var d = new Date(ts * 1000);
        return d.toLocaleDateString('pt-BR') + ' ' + d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    }

    var CATEGORIES = {
        image: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'tiff', 'tif', 'heic'],
        document: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'txt', 'csv', 'md', 'xml', 'json', 'rtf', 'log'],
        archive: ['zip', 'rar', '7z', 'tar', 'gz', 'bz2'],
        media: ['mp4', 'webm', 'mov', 'avi', 'mkv', 'mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac']
    };

    var ICONS = { dir: '📁', image: '🖼️', document: '📄', archive: '🗜️', media: '🎬', other: '📎' };

    function categoryOf(item) {
        if (item.type === 'dir') return 'dir';
        for (var cat in CATEGORIES) {
            if (CATEGORIES[cat].indexOf(item.ext) !== -1) return cat;
        }
        return 'other';
    }

    function previewTypeOf(ext) {
        if (CATEGORIES.image.indexOf(ext) !== -1) return 'image';
        if (ext === 'pdf') return 'pdf';
        if (['txt', 'csv', 'md', 'xml', 'json', 'log'].indexOf(ext) !== -1) return 'text';
        if (['mp4', 'webm', 'mov', 'ogg'].indexOf(ext) !== -1) return 'video';
        if (['mp3', 'wav', 'm4a', 'flac', 'aac', 'ogg'].indexOf(ext) !== -1) return 'audio';
        return null;
    }

    function fileUrl(path, inline) {
        return 'download.php?f=' + encodeURIComponent(path) + (inline ? '&mode=inline' : '');
    }

    /* ------------------------------------------------------- dark mode */

    function initDarkMode() {
        var saved = localStorage.getItem('theme');
        if (saved === 'dark' || (!saved && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
        var btn = $('darkModeToggle');
        if (btn) btn.addEventListener('click', function () {
            var dark = document.documentElement.classList.toggle('dark');
            localStorage.setItem('theme', dark ? 'dark' : 'light');
        });
    }

    /* ------------------------------------------------------------ login */

    function initLogin() {
        var form = $('loginForm');
        if (!form) return;
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var fd = new FormData();
            fd.append('username', $('loginUser').value);
            fd.append('password', $('loginPass').value);
            api('login', { method: 'POST', form: fd }).then(function (r) {
                if (r.ok) { location.reload(); }
                else { showMessage(r.error || 'Falha no login.', false); }
            });
        });
    }

    /* -------------------------------------------------------- listagem */

    function loadList() {
        api('list', { query: '&path=' + encodeURIComponent(state.path) }).then(function (r) {
            if (!r.ok) { showMessage(r.error || 'Erro ao listar.', false); return; }
            state.items = r.items;
            render();
        });
    }

    function visibleItems() {
        var q = state.search.toLowerCase();
        var list = state.items.filter(function (it) {
            if (q && it.name.toLowerCase().indexOf(q) === -1) return false;
            if (state.filter === 'all' || it.type === 'dir') return true;
            return categoryOf(it) === state.filter;
        });
        var parts = state.sort.split('-');
        var key = parts[0], dir = parts[1] === 'asc' ? 1 : -1;
        list.sort(function (a, b) {
            if (a.type !== b.type) return a.type === 'dir' ? -1 : 1; // pastas primeiro
            var va, vb;
            if (key === 'name') { va = a.name.toLowerCase(); vb = b.name.toLowerCase(); }
            else if (key === 'size') { va = a.size || 0; vb = b.size || 0; }
            else { va = a.mtime; vb = b.mtime; }
            return va < vb ? -dir : va > vb ? dir : 0;
        });
        return list;
    }

    function renderBreadcrumb() {
        var nav = $('breadcrumb');
        nav.replaceChildren();
        var rootBtn = el('button', 'text-blue-600 dark:text-blue-400 hover:underline font-medium', '🏠 Início');
        rootBtn.addEventListener('click', function () { navigate(''); });
        nav.appendChild(rootBtn);
        if (!state.path) return;
        var acc = '';
        state.path.split('/').forEach(function (part) {
            acc = acc ? acc + '/' + part : part;
            nav.appendChild(el('span', 'text-gray-400', '›'));
            var btn = el('button', 'text-blue-600 dark:text-blue-400 hover:underline', part);
            var target = acc;
            btn.addEventListener('click', function () { navigate(target); });
            nav.appendChild(btn);
        });
    }

    function actionButton(symbol, title, handler, extraClass) {
        var b = el('button', 'p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors ' + (extraClass || ''), symbol);
        b.title = title;
        b.addEventListener('click', function (e) { e.stopPropagation(); handler(); });
        return b;
    }

    function render() {
        renderBreadcrumb();
        var list = $('fileList');
        list.replaceChildren();
        var items = visibleItems();
        $('emptyState').classList.toggle('hidden', items.length > 0);

        items.forEach(function (item) {
            var row = el('div', 'bg-white dark:bg-gray-800 rounded-lg shadow-sm hover:shadow-md transition-shadow p-3 flex items-center gap-3');
            var cat = categoryOf(item);

            // miniatura / ícone
            if (cat === 'image') {
                var img = document.createElement('img');
                img.src = fileUrl(item.path, true);
                img.loading = 'lazy';
                img.className = 'w-12 h-12 object-cover rounded border border-gray-200 dark:border-gray-600 flex-shrink-0';
                img.addEventListener('error', function () {
                    img.replaceWith(el('div', 'w-12 h-12 flex items-center justify-center text-2xl flex-shrink-0', ICONS.image));
                });
                row.appendChild(img);
            } else {
                row.appendChild(el('div', 'w-12 h-12 flex items-center justify-center text-3xl flex-shrink-0', ICONS[cat]));
            }

            // nome + meta
            var info = el('div', 'flex-grow min-w-0' + (item.type === 'dir' ? ' cursor-pointer' : ''));
            info.appendChild(el('div', 'font-medium truncate', item.name));
            var meta = item.type === 'dir'
                ? 'Pasta · ' + formatDate(item.mtime)
                : item.sizeHuman + ' · ' + formatDate(item.mtime);
            info.appendChild(el('div', 'text-xs text-gray-500 dark:text-gray-400', meta));
            if (item.type === 'dir') {
                info.addEventListener('click', function () { navigate(item.path); });
            }
            row.appendChild(info);

            // ações
            var actions = el('div', 'flex items-center flex-shrink-0');
            if (item.type === 'dir') {
                actions.appendChild(actionButton('📂', 'Abrir', function () { navigate(item.path); }));
            } else {
                var pt = previewTypeOf(item.ext);
                if (pt) actions.appendChild(actionButton('👁️', 'Visualizar', function () { openPreview(item, pt); }));
                actions.appendChild(actionButton('🔗', 'Compartilhar', function () { openShare(item); }));
                var dl = el('a', 'p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors', '⬇️');
                dl.href = fileUrl(item.path);
                dl.title = 'Baixar';
                actions.appendChild(dl);
            }
            actions.appendChild(actionButton('✏️', 'Renomear', function () { renameItem(item); }));
            actions.appendChild(actionButton('🗑️', 'Excluir', function () { deleteItem(item); }, 'text-red-500'));
            row.appendChild(actions);

            list.appendChild(row);
        });
    }

    function navigate(path) {
        state.path = path;
        state.search = '';
        var si = $('searchInput');
        if (si) si.value = '';
        loadList();
    }

    /* ---------------------------------------------------------- ações */

    function deleteItem(item) {
        var label = item.type === 'dir' ? 'a pasta' : 'o arquivo';
        if (!confirm('Excluir ' + label + ' "' + item.name + '"?')) return;
        var fd = new FormData();
        fd.append('target', item.path);
        api('delete', { method: 'POST', form: fd }).then(function (r) {
            if (r.ok) { showMessage('Excluído com sucesso.', true); loadList(); }
            else showMessage(r.error || 'Erro ao excluir.', false);
        });
    }

    function renameItem(item) {
        var newName = prompt('Novo nome:', item.name);
        if (!newName || newName === item.name) return;
        var fd = new FormData();
        fd.append('target', item.path);
        fd.append('newName', newName);
        api('rename', { method: 'POST', form: fd }).then(function (r) {
            if (r.ok) { showMessage('Renomeado com sucesso.', true); loadList(); }
            else showMessage(r.error || 'Erro ao renomear.', false);
        });
    }

    function createFolder() {
        var name = prompt('Nome da nova pasta:');
        if (!name) return;
        var fd = new FormData();
        fd.append('path', state.path);
        fd.append('name', name);
        api('mkdir', { method: 'POST', form: fd }).then(function (r) {
            if (r.ok) { showMessage('Pasta criada.', true); loadList(); }
            else showMessage(r.error || 'Erro ao criar pasta.', false);
        });
    }

    /* ---------------------------------------------------------- upload */

    function uploadFiles(fileList) {
        var files = Array.prototype.slice.call(fileList);
        if (!files.length) return;
        if (files.length > 20) { showMessage('Máximo de 20 arquivos por envio.', false); return; }
        var queue = $('uploadQueue');
        var done = 0, failed = 0;

        files.forEach(function (file) {
            var rowBar = el('div', 'bg-gray-50 dark:bg-gray-700 rounded-lg p-3');
            var head = el('div', 'flex justify-between text-sm mb-1');
            head.appendChild(el('span', 'truncate mr-2', file.name));
            var pct = el('span', 'text-blue-600 dark:text-blue-300 flex-shrink-0', '0%');
            head.appendChild(pct);
            rowBar.appendChild(head);
            var track = el('div', 'w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2 overflow-hidden');
            var bar = el('div', 'bg-gradient-to-r from-blue-500 to-blue-600 h-2 rounded-full transition-all');
            bar.style.width = '0%';
            track.appendChild(bar);
            rowBar.appendChild(track);
            var detail = el('div', 'text-xs text-gray-500 dark:text-gray-300 mt-1', 'Aguardando...');
            rowBar.appendChild(detail);
            queue.appendChild(rowBar);

            var fd = new FormData();
            fd.append('path', state.path);
            fd.append('files[]', file);

            var xhr = new XMLHttpRequest();
            var startTime = Date.now();
            xhr.upload.addEventListener('progress', function (e) {
                if (!e.lengthComputable) return;
                var p = Math.round((e.loaded / e.total) * 100);
                bar.style.width = p + '%';
                pct.textContent = p + '%';
                var elapsed = (Date.now() - startTime) / 1000;
                var speed = e.loaded / Math.max(elapsed, 0.1);
                var remaining = speed > 0 ? Math.ceil((e.total - e.loaded) / speed) : 0;
                detail.textContent = (speed / 1024 > 1024
                    ? (speed / 1048576).toFixed(1) + ' MB/s'
                    : (speed / 1024).toFixed(0) + ' KB/s')
                    + ' · restam ~' + remaining + 's';
            });
            xhr.addEventListener('load', function () {
                var r;
                try { r = JSON.parse(xhr.responseText); } catch (e) { r = { ok: false }; }
                var okFile = r.ok || (r.saved && r.saved.length);
                if (okFile) {
                    done++;
                    detail.textContent = '✅ Concluído' + (r.saved && r.saved[0] !== file.name ? ' como "' + r.saved[0] + '"' : '');
                    bar.className = 'bg-green-500 h-2 rounded-full';
                    bar.style.width = '100%';
                } else {
                    failed++;
                    var msg = (r.errors && r.errors[0] && r.errors[0].error) || r.error || 'Erro no envio.';
                    detail.textContent = '❌ ' + msg;
                    bar.className = 'bg-red-500 h-2 rounded-full';
                    bar.style.width = '100%';
                }
                if (done + failed === files.length) {
                    loadList();
                    if (failed === 0 && window.confetti) {
                        confetti({ particleCount: 120, spread: 70, origin: { y: 0.6 } });
                    }
                    setTimeout(function () { queue.replaceChildren(); }, 6000);
                }
            });
            xhr.addEventListener('error', function () {
                failed++;
                detail.textContent = '❌ Erro de rede.';
            });
            xhr.open('POST', 'api.php?action=upload');
            xhr.setRequestHeader('X-CSRF-Token', window.DRIVE.csrf || '');
            xhr.send(fd);
        });
    }

    function initDragAndDrop() {
        var area = $('dropArea');
        if (!area) return;
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(function (evt) {
            area.addEventListener(evt, function (e) { e.preventDefault(); e.stopPropagation(); });
        });
        ['dragenter', 'dragover'].forEach(function (evt) {
            area.addEventListener(evt, function () { area.classList.add('border-blue-500', 'bg-blue-50', 'dark:bg-gray-700'); });
        });
        ['dragleave', 'drop'].forEach(function (evt) {
            area.addEventListener(evt, function () { area.classList.remove('border-blue-500', 'bg-blue-50', 'dark:bg-gray-700'); });
        });
        area.addEventListener('drop', function (e) { uploadFiles(e.dataTransfer.files); });
        area.addEventListener('click', function (e) {
            if (e.target.id !== 'chooseBtn') $('fileInput').click();
        });
        $('chooseBtn').addEventListener('click', function (e) { e.stopPropagation(); $('fileInput').click(); });
        $('fileInput').addEventListener('change', function () {
            uploadFiles(this.files);
            this.value = '';
        });
    }

    /* --------------------------------------------------------- preview */

    var imgState = { zoom: 1, rotation: 0 };

    function openPreview(item, type) {
        var modal = $('previewModal');
        var body = $('previewBody');
        $('previewTitle').textContent = item.name;
        body.replaceChildren();
        $('imgControls').classList.toggle('hidden', type !== 'image');
        imgState = { zoom: 1, rotation: 0 };

        var url = fileUrl(item.path, true);
        if (type === 'image') {
            var img = document.createElement('img');
            img.src = url;
            img.id = 'previewImg';
            img.className = 'max-w-full max-h-[70vh] transition-transform';
            body.appendChild(img);
        } else if (type === 'pdf') {
            var frame = document.createElement('iframe');
            frame.src = url;
            frame.className = 'w-full h-[70vh] rounded';
            body.appendChild(frame);
        } else if (type === 'video') {
            var video = document.createElement('video');
            video.src = url;
            video.controls = true;
            video.className = 'max-w-full max-h-[70vh] rounded';
            body.appendChild(video);
        } else if (type === 'audio') {
            var audio = document.createElement('audio');
            audio.src = url;
            audio.controls = true;
            body.appendChild(audio);
        } else if (type === 'text') {
            var pre = el('pre', 'text-xs whitespace-pre-wrap break-words w-full max-h-[70vh] overflow-auto', 'Carregando...');
            body.appendChild(pre);
            fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) {
                pre.textContent = t.length > 200000 ? t.slice(0, 200000) + '\n\n[... arquivo truncado na visualização ...]' : t;
            });
        }
        modal.classList.remove('hidden');
    }

    function applyImgTransform() {
        var img = $('previewImg');
        if (img) img.style.transform = 'scale(' + imgState.zoom + ') rotate(' + imgState.rotation + 'deg)';
    }

    function initPreview() {
        if (!$('previewModal')) return;
        $('closePreview').addEventListener('click', function () { $('previewModal').classList.add('hidden'); });
        $('previewModal').addEventListener('click', function (e) {
            if (e.target === this) this.classList.add('hidden');
        });
        $('zoomIn').addEventListener('click', function () { imgState.zoom = Math.min(imgState.zoom + 0.25, 4); applyImgTransform(); });
        $('zoomOut').addEventListener('click', function () { imgState.zoom = Math.max(imgState.zoom - 0.25, 0.25); applyImgTransform(); });
        $('rotateBtn').addEventListener('click', function () { imgState.rotation = (imgState.rotation + 90) % 360; applyImgTransform(); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                ['previewModal', 'shareModal', 'passwdModal'].forEach(function (id) {
                    var m = $(id);
                    if (m) m.classList.add('hidden');
                });
            }
        });
    }

    /* ----------------------------------------------------------- share */

    var shareDuration = '24h';

    function openShare(item) {
        state.shareTarget = item;
        $('shareFileName').textContent = item.name;
        $('shareStep1').classList.remove('hidden');
        $('shareStep2').classList.add('hidden');
        $('shareModal').classList.remove('hidden');
    }

    function initShare() {
        if (!$('shareModal')) return;
        Array.prototype.forEach.call(document.querySelectorAll('.dur-btn'), function (btn) {
            btn.addEventListener('click', function () {
                shareDuration = btn.dataset.dur;
                Array.prototype.forEach.call(document.querySelectorAll('.dur-btn'), function (b) {
                    b.className = 'dur-btn bg-gray-100 dark:bg-gray-700 rounded-lg py-2 text-sm hover:bg-blue-100';
                });
                btn.className = 'dur-btn bg-blue-600 text-white rounded-lg py-2 text-sm';
            });
        });
        $('shareCreate').addEventListener('click', function () {
            var fd = new FormData();
            fd.append('target', state.shareTarget.path);
            fd.append('duration', shareDuration);
            api('share', { method: 'POST', form: fd }).then(function (r) {
                if (!r.ok) { showMessage(r.error || 'Erro ao gerar link.', false); return; }
                $('shareUrl').value = r.url;
                $('shareExpiry').textContent = 'Válido até ' + formatDate(r.expires);
                $('shareStep1').classList.add('hidden');
                $('shareStep2').classList.remove('hidden');
            });
        });
        $('shareCopy').addEventListener('click', function () {
            var input = $('shareUrl');
            input.select();
            (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.reject())
                .catch(function () { document.execCommand('copy'); });
            showMessage('Link copiado!', true);
        });
        $('shareClose').addEventListener('click', function () { $('shareModal').classList.add('hidden'); });
    }

    /* ----------------------------------------------------- troca senha */

    function initPasswd() {
        if (!$('passwdModal')) return;
        $('passwdBtn').addEventListener('click', function () { $('passwdModal').classList.remove('hidden'); });
        $('passwdClose').addEventListener('click', function () { $('passwdModal').classList.add('hidden'); });
        $('passwdForm').addEventListener('submit', function (e) {
            e.preventDefault();
            var fd = new FormData();
            fd.append('current', $('passwdCurrent').value);
            fd.append('new', $('passwdNew').value);
            api('passwd', { method: 'POST', form: fd }).then(function (r) {
                if (r.ok) {
                    showMessage('Senha alterada com sucesso.', true);
                    $('passwdModal').classList.add('hidden');
                    $('passwdCurrent').value = '';
                    $('passwdNew').value = '';
                } else {
                    showMessage(r.error || 'Erro ao alterar a senha.', false);
                }
            });
        });
    }

    /* ------------------------------------------------------------ init */

    document.addEventListener('DOMContentLoaded', function () {
        initDarkMode();
        initLogin();
        if (!window.DRIVE.logged) return;

        $('userLabel').textContent = '👤 ' + (window.DRIVE.user.nome || window.DRIVE.user.username);
        $('logoutBtn').addEventListener('click', function () {
            api('logout', { method: 'POST' }).then(function () { location.reload(); });
        });
        $('newFolderBtn').addEventListener('click', createFolder);
        $('sortSelect').addEventListener('change', function () { state.sort = this.value; render(); });
        $('searchInput').addEventListener('input', function () { state.search = this.value; render(); });
        Array.prototype.forEach.call(document.querySelectorAll('.filter-btn'), function (btn) {
            btn.addEventListener('click', function () {
                state.filter = btn.dataset.filter;
                Array.prototype.forEach.call(document.querySelectorAll('.filter-btn'), function (b) {
                    b.className = 'filter-btn bg-white dark:bg-gray-800 shadow rounded-lg px-3 py-2';
                });
                btn.className = 'filter-btn bg-blue-600 text-white rounded-lg px-3 py-2';
                render();
            });
        });

        initDragAndDrop();
        initPreview();
        initShare();
        initPasswd();
        loadList();
    });
})();
