/*
 * Troca de Arquivos · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/* ALEQUIZAO-DRIVE v2.1 — frontend (Designi Alequizao / estilo Drive / PWA)
 * Renderização 100% via DOM API (textContent) — nada de innerHTML com dados do usuário.
 * Tempo real: polling 5s com pausa em aba oculta e refresh no retorno.
 */
(function () {
    'use strict';

    var state = {
        view: 'drive',        // drive | recent
        path: '',
        items: [],
        filter: 'all',
        search: '',
        sort: 'date-desc',
        layout: localStorage.getItem('layout') || (window.matchMedia('(max-width: 900px)').matches ? 'lista' : 'grade'), // grade | lista
        shareTarget: null,
        signature: '',
        uploading: 0
    };

    /* ---------------------------------------------------------- helpers */

    function $(id) { return document.getElementById(id); }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = text;
        return node;
    }

    function icone(classes) {
        var i = document.createElement('i');
        i.className = classes;
        return i;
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
            return r.json().catch(function () { return { ok: false, error: 'Resposta inválida do servidor.' }; });
        });
    }

    function flash(msg, ok) {
        var box = $('flash');
        box.textContent = msg;
        box.className = 'flash aberto ' + (ok ? 'ok' : 'erro');
        clearTimeout(box._t);
        box._t = setTimeout(function () { box.className = 'flash'; }, 4000);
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

    var FA = {
        dir: 'fa-solid fa-folder',
        image: 'fa-regular fa-image',
        document: 'fa-regular fa-file-lines',
        pdf: 'fa-regular fa-file-pdf',
        planilha: 'fa-regular fa-file-excel',
        archive: 'fa-regular fa-file-zipper',
        media: 'fa-regular fa-file-video',
        audio: 'fa-regular fa-file-audio',
        other: 'fa-regular fa-file'
    };

    function categoryOf(item) {
        if (item.type === 'dir') return 'dir';
        for (var cat in CATEGORIES) {
            if (CATEGORIES[cat].indexOf(item.ext) !== -1) return cat;
        }
        return 'other';
    }

    function faOf(item) {
        if (item.type === 'dir') return FA.dir;
        if (item.ext === 'pdf') return FA.pdf;
        if (['xls', 'xlsx', 'csv', 'ods'].indexOf(item.ext) !== -1) return FA.planilha;
        if (['mp3', 'wav', 'm4a', 'flac', 'aac'].indexOf(item.ext) !== -1) return FA.audio;
        return FA[categoryOf(item)] || FA.other;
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

    /**
     * Miniatura em cache no servidor. A grade nunca carrega o original:
     * uma foto de 4 MB vira ~30 KB, o que é a diferença entre o site
     * "pesado" e instantâneo — principalmente no celular.
     */
    function thumbUrl(path, lado) {
        return 'thumb.php?f=' + encodeURIComponent(path) + '&s=' + lado;
    }

    function thumbSize() {
        if (state.layout !== 'grade') return 200;                 // lista: ícone pequeno
        return window.devicePixelRatio > 1.5 && !isMobile() ? 800 : 400;
    }

    function modalAberto() {
        return document.querySelector('.modal.aberto, .sheet.aberto') !== null;
    }

    function isMobile() {
        return window.matchMedia('(max-width: 900px)').matches;
    }

    /* ------------------------------------------------------- dark mode */

    function initDarkMode() {
        var saved = localStorage.getItem('theme');
        if (saved === 'dark' || (!saved && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.setAttribute('data-theme', 'dark');
        }
        var btn = $('darkModeToggle');
        if (btn) btn.addEventListener('click', function () {
            var dark = document.documentElement.getAttribute('data-theme') === 'dark';
            document.documentElement.setAttribute('data-theme', dark ? 'light' : 'dark');
            localStorage.setItem('theme', dark ? 'light' : 'dark');
        });
    }

    /* ------------------------------------------------------------ login */

    function initLogin() {
        var form = $('loginForm');
        if (!form) return;
        $('togglePass').addEventListener('click', function () {
            var inp = $('loginPass');
            var mostrar = inp.type === 'password';
            inp.type = mostrar ? 'text' : 'password';
            this.firstChild.className = mostrar ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
        });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var btn = $('btnEntrar');
            btn.disabled = true;
            var fd = new FormData();
            fd.append('username', $('loginUser').value);
            fd.append('password', $('loginPass').value);
            api('login', { method: 'POST', form: fd }).then(function (r) {
                if (r.ok) { location.reload(); }
                else { btn.disabled = false; flash(r.error || 'Falha no login.', false); }
            }).catch(function () { btn.disabled = false; flash('Erro de conexão.', false); });
        });
    }

    /* -------------------------------------------------------- listagem */

    function assinatura(items) {
        return items.map(function (i) { return i.path + '|' + i.mtime + '|' + (i.size || 0); }).join(';');
    }

    function loadList(silencioso) {
        var req = state.view === 'recent'
            ? api('recent')
            : api('list', { query: '&path=' + encodeURIComponent(state.path) });
        req.then(function (r) {
            if (!r.ok) { if (!silencioso) flash(r.error || 'Erro ao listar.', false); return; }
            var sig = assinatura(r.items);
            if (sig === state.signature && silencioso) return; // nada mudou: não repinta
            state.signature = sig;
            state.items = r.items;
            render();
        }).catch(function () { /* polling nunca quebra a tela */ });
    }

    function visibleItems() {
        var q = state.search.toLowerCase();
        var list = state.items.filter(function (it) {
            if (q && it.name.toLowerCase().indexOf(q) === -1) return false;
            if (state.filter === 'all' || it.type === 'dir') return true;
            return categoryOf(it) === state.filter;
        });
        if (state.view === 'recent') return list; // já vem ordenado por data
        var parts = state.sort.split('-');
        var key = parts[0], dir = parts[1] === 'asc' ? 1 : -1;
        list.sort(function (a, b) {
            if (a.type !== b.type) return a.type === 'dir' ? -1 : 1;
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
        if (state.view === 'recent') {
            var b = el('button', '', ' Recentes');
            b.prepend(icone('fa-solid fa-clock-rotate-left'));
            nav.appendChild(b);
            return;
        }
        var rootBtn = el('button', '', ' Meu Drive');
        rootBtn.prepend(icone('fa-solid fa-hard-drive'));
        rootBtn.addEventListener('click', function () { navigate(''); });
        nav.appendChild(rootBtn);
        if (!state.path) return;
        var acc = '';
        state.path.split('/').forEach(function (part) {
            acc = acc ? acc + '/' + part : part;
            nav.appendChild(el('span', 'sep', '›'));
            var btn = el('button', '', part);
            var target = acc;
            btn.addEventListener('click', function () { navigate(target); });
            nav.appendChild(btn);
        });
    }

    /* desktop: o cartão tem overflow hidden, então o menu é levado para o body e fixado ao lado do botão */
    function abrirMenuCtx(menu, ancora) {
        var r = ancora.getBoundingClientRect();
        menu.classList.add('aberto');
        menu.classList.add('flutuante');
        document.body.appendChild(menu);
        var mw = menu.offsetWidth || 180, mh = menu.offsetHeight || 200;
        var left = Math.min(r.right - mw, window.innerWidth - mw - 8);
        var top = r.bottom + 4;
        if (top + mh > window.innerHeight - 8) top = Math.max(8, r.top - mh - 4);
        menu.style.left = Math.max(8, left) + 'px';
        menu.style.top = top + 'px';
    }

    function fecharMenusCtx() {
        Array.prototype.forEach.call(document.querySelectorAll('.menu-ctx.aberto, .sheet.aberto'), function (m) {
            m.classList.remove('aberto');
        });
        $('menuNovo').classList.remove('aberto');
    }

    /* ------------------------------------------- bottom sheet (mobile) */

    function sheetAcao(fa, rotulo, handler, perigo) {
        var b = el('button', 'acao' + (perigo ? ' perigo' : ''), ' ' + rotulo);
        b.prepend(icone(fa));
        b.addEventListener('click', function (e) { e.stopPropagation(); fecharMenusCtx(); handler(); });
        return b;
    }

    function abrirSheetItem(item) {
        $('sheetIcone').className = faOf(item);
        $('sheetTitulo').textContent = item.name;
        $('sheetMeta').textContent = item.type === 'dir'
            ? 'Pasta · ' + formatDate(item.mtime)
            : (item.sizeHuman || '') + ' · ' + formatDate(item.mtime);
        var acoes = $('sheetAcoes');
        acoes.replaceChildren();
        if (item.type !== 'dir') {
            var pt = previewTypeOf(item.ext);
            if (pt) acoes.appendChild(sheetAcao('fa-regular fa-eye', 'Visualizar', function () { openPreview(item, pt); }));
            acoes.appendChild(sheetAcao('fa-solid fa-link', 'Compartilhar', function () { openShare(item); }));
            acoes.appendChild(sheetAcao('fa-solid fa-download', 'Baixar', function () { window.location = fileUrl(item.path); }));
        } else {
            acoes.appendChild(sheetAcao('fa-regular fa-folder-open', 'Abrir', function () { navigate(item.path); }));
        }
        acoes.appendChild(sheetAcao('fa-solid fa-pen', 'Renomear', function () { renameItem(item); }));
        acoes.appendChild(sheetAcao('fa-solid fa-trash', 'Excluir', function () { deleteItem(item); }, true));
        $('actionSheet').classList.add('aberto');
    }

    function abrirSheetMenu() {
        var acoes = $('menuSheetAcoes');
        acoes.replaceChildren();
        var dark = document.documentElement.getAttribute('data-theme') === 'dark';
        acoes.appendChild(sheetAcao(dark ? 'fa-solid fa-sun' : 'fa-solid fa-moon', dark ? 'Modo claro' : 'Modo escuro', function () {
            $('darkModeToggle').click();
        }));
        acoes.appendChild(sheetAcao('fa-solid fa-key', 'Trocar senha', function () { $('passwdModal').classList.add('aberto'); }));
        acoes.appendChild(sheetAcao('fa-solid fa-right-from-bracket', 'Sair (' + (window.DRIVE.user.nome || window.DRIVE.user.username) + ')', function () {
            api('logout', { method: 'POST' }).then(function () { location.reload(); });
        }, true));
        $('menuSheet').classList.add('aberto');
    }

    function menuItem(fa, rotulo, handler, perigo) {
        var b = el('button', perigo ? 'perigo' : '', ' ' + rotulo);
        b.prepend(icone(fa));
        b.addEventListener('click', function (e) { e.stopPropagation(); fecharMenusCtx(); handler(); });
        return b;
    }

    function render() {
        renderBreadcrumb();
        var area = $('fileArea');
        area.className = state.layout;
        area.replaceChildren();
        var items = visibleItems();
        $('emptyState').style.display = items.length ? 'none' : 'block';
        $('viewToggle').replaceChildren(icone(state.layout === 'grade' ? 'fa-solid fa-list' : 'fa-solid fa-table-cells'));
        $('sortSelect').style.display = state.view === 'recent' ? 'none' : '';

        var lado = thumbSize();
        items.forEach(function (item) {
            var card = el('div', 'cartao');
            var cat = categoryOf(item);

            // thumb
            var thumb = el('div', 'thumb');
            if (cat === 'image') {
                var img = document.createElement('img');
                img.src = thumbUrl(item.path, lado);
                img.loading = 'lazy';
                img.decoding = 'async';
                img.alt = '';
                img.addEventListener('error', function () { img.replaceWith(icone(FA.image)); });
                thumb.appendChild(img);
            } else {
                thumb.appendChild(icone(faOf(item)));
            }
            thumb.addEventListener('click', function () { abrirItem(item); });
            card.appendChild(thumb);

            // info + kebab
            var info = el('div', 'info');
            info.appendChild(icone(faOf(item) + ' tipo'));
            var nome = el('span', 'nome', item.name);
            nome.title = item.name;
            info.appendChild(nome);
            var meta = el('span', 'meta', item.type === 'dir' ? formatDate(item.mtime) : (item.sizeHuman || ''));
            info.appendChild(meta);

            // ações rápidas sempre visíveis no mobile (lista): visualizar e baixar
            if (item.type !== 'dir') {
                var ptR = previewTypeOf(item.ext);
                if (ptR) {
                    var bVer = el('button', 'btn-kebab acao-rapida');
                    bVer.title = 'Visualizar';
                    bVer.appendChild(icone('fa-regular fa-eye'));
                    bVer.addEventListener('click', function (e) { e.stopPropagation(); openPreview(item, ptR); });
                    info.appendChild(bVer);
                }
                var bBaixar = el('button', 'btn-kebab acao-rapida');
                bBaixar.title = 'Baixar';
                bBaixar.appendChild(icone('fa-solid fa-download'));
                bBaixar.addEventListener('click', function (e) { e.stopPropagation(); window.location = fileUrl(item.path); });
                info.appendChild(bBaixar);
            }

            var kebab = el('button', 'btn-kebab');
            kebab.appendChild(icone('fa-solid fa-ellipsis-vertical'));
            var menu = el('div', 'menu-ctx');
            if (item.type !== 'dir') {
                var pt = previewTypeOf(item.ext);
                if (pt) menu.appendChild(menuItem('fa-regular fa-eye', 'Visualizar', function () { openPreview(item, pt); }));
                menu.appendChild(menuItem('fa-solid fa-link', 'Compartilhar', function () { openShare(item); }));
                menu.appendChild(menuItem('fa-solid fa-download', 'Baixar', function () { window.location = fileUrl(item.path); }));
            } else {
                menu.appendChild(menuItem('fa-regular fa-folder-open', 'Abrir', function () { navigate(item.path); }));
            }
            menu.appendChild(menuItem('fa-solid fa-pen', 'Renomear', function () { renameItem(item); }));
            menu.appendChild(menuItem('fa-solid fa-trash', 'Excluir', function () { deleteItem(item); }, true));
            kebab.addEventListener('click', function (e) {
                e.stopPropagation();
                if (isMobile()) { fecharMenusCtx(); abrirSheetItem(item); return; }
                var estava = menu.classList.contains('aberto');
                fecharMenusCtx();
                if (!estava) abrirMenuCtx(menu, kebab);
            });
            info.appendChild(kebab);
            card.appendChild(info);
            card.appendChild(menu);

            // caminho (na visão Recentes mostra onde o arquivo está)
            if (state.view === 'recent' && item.path.indexOf('/') !== -1) {
                var pasta = item.path.substring(0, item.path.lastIndexOf('/'));
                var cam = el('div', 'caminho', '📁 ' + pasta);
                cam.title = pasta;
                card.appendChild(cam);
            }

            area.appendChild(card);
        });
    }

    function abrirItem(item) {
        if (item.type === 'dir') { navigate(item.path); return; }
        var pt = previewTypeOf(item.ext);
        if (pt) openPreview(item, pt);
        else window.location = fileUrl(item.path);
    }

    function navigate(path) {
        state.view = 'drive';
        state.path = path;
        state.search = '';
        state.signature = '';
        $('searchInput').value = '';
        setNav('drive');
        loadList();
    }

    function setNav(view) {
        $('navDrive').className = view === 'drive' ? 'ativo' : '';
        $('navRecentes').className = view === 'recent' ? 'ativo' : '';
        if ($('bottomNav')) setNavInferior(view);
    }

    /* ---------------------------------------------------------- ações */

    function deleteItem(item) {
        var label = item.type === 'dir' ? 'a pasta' : 'o arquivo';
        if (!confirm('Excluir ' + label + ' "' + item.name + '"?')) return;
        var fd = new FormData();
        fd.append('target', item.path);
        api('delete', { method: 'POST', form: fd }).then(function (r) {
            if (r.ok) { flash('Excluído com sucesso.', true); state.signature = ''; loadList(); }
            else flash(r.error || 'Erro ao excluir.', false);
        });
    }

    function renameItem(item) {
        var newName = prompt('Novo nome:', item.name);
        if (!newName || newName === item.name) return;
        var fd = new FormData();
        fd.append('target', item.path);
        fd.append('newName', newName);
        api('rename', { method: 'POST', form: fd }).then(function (r) {
            if (r.ok) { flash('Renomeado com sucesso.', true); state.signature = ''; loadList(); }
            else flash(r.error || 'Erro ao renomear.', false);
        });
    }

    function createFolder() {
        var name = prompt('Nome da nova pasta:');
        if (!name) return;
        var fd = new FormData();
        fd.append('path', state.view === 'recent' ? '' : state.path);
        fd.append('name', name);
        api('mkdir', { method: 'POST', form: fd }).then(function (r) {
            if (r.ok) { flash('Pasta criada.', true); state.signature = ''; loadList(); }
            else flash(r.error || 'Erro ao criar pasta.', false);
        });
    }

    /* ---------------------------------------------------------- upload */

    function uploadFiles(fileList) {
        var files = Array.prototype.slice.call(fileList);
        if (!files.length) return;
        if (files.length > 20) { flash('Máximo de 20 arquivos por envio.', false); return; }
        var destino = state.view === 'recent' ? '' : state.path;
        var widget = $('widgetUploads');
        var itens = $('widgetItens');
        widget.classList.add('aberto');
        var done = 0, failed = 0;
        state.uploading += files.length;
        $('widgetTitulo').textContent = 'Enviando ' + files.length + ' arquivo(s)...';

        files.forEach(function (file) {
            var row = el('div', 'item-up');
            var l1 = el('div', 'linha1');
            l1.appendChild(el('span', 'nome', file.name));
            var pct = el('span', 'pct', '0%');
            l1.appendChild(pct);
            row.appendChild(l1);
            var trilha = el('div', 'trilha');
            var barra = el('div', 'barra');
            trilha.appendChild(barra);
            row.appendChild(trilha);
            var detalhe = el('div', 'detalhe', 'Aguardando...');
            row.appendChild(detalhe);
            itens.appendChild(row);

            var fd = new FormData();
            fd.append('path', destino);
            fd.append('files[]', file);

            var xhr = new XMLHttpRequest();
            var t0 = Date.now();
            xhr.upload.addEventListener('progress', function (e) {
                if (!e.lengthComputable) return;
                var p = Math.round((e.loaded / e.total) * 100);
                barra.style.width = p + '%';
                pct.textContent = p + '%';
                var dt = (Date.now() - t0) / 1000;
                var v = e.loaded / Math.max(dt, 0.1);
                var resta = v > 0 ? Math.ceil((e.total - e.loaded) / v) : 0;
                detalhe.textContent = (v > 1048576 ? (v / 1048576).toFixed(1) + ' MB/s' : (v / 1024).toFixed(0) + ' KB/s') + ' · restam ~' + resta + 's';
            });
            function fim(okFile, msg) {
                state.uploading--;
                if (okFile) { done++; barra.style.background = '#1e9e57'; detalhe.textContent = '✓ ' + (msg || 'Concluído'); }
                else { failed++; barra.style.background = '#d9433a'; detalhe.textContent = '✗ ' + (msg || 'Erro'); }
                barra.style.width = '100%';
                if (done + failed === files.length) {
                    $('widgetTitulo').textContent = failed
                        ? done + ' enviado(s), ' + failed + ' com erro'
                        : done + ' arquivo(s) enviado(s) ✓';
                    state.signature = '';
                    loadList();
                    if (!failed) setTimeout(function () { widget.classList.remove('aberto'); itens.replaceChildren(); }, 5000);
                }
            }
            xhr.addEventListener('load', function () {
                var r;
                try { r = JSON.parse(xhr.responseText); } catch (e) { r = { ok: false }; }
                if (r.ok || (r.saved && r.saved.length)) {
                    fim(true, r.saved && r.saved[0] !== file.name ? 'Salvo como "' + r.saved[0] + '"' : null);
                } else {
                    fim(false, (r.errors && r.errors[0] && r.errors[0].error) || r.error || 'Erro no envio.');
                }
            });
            xhr.addEventListener('error', function () { fim(false, 'Erro de rede.'); });
            xhr.open('POST', 'api.php?action=upload');
            xhr.setRequestHeader('X-CSRF-Token', window.DRIVE.csrf || '');
            xhr.send(fd);
        });
    }

    function initUploadUI() {
        $('fileInput').addEventListener('change', function () { uploadFiles(this.files); this.value = ''; });
        $('widgetFechar').addEventListener('click', function () {
            $('widgetUploads').classList.remove('aberto');
            $('widgetItens').replaceChildren();
        });

        // arrastar e soltar em qualquer lugar da tela
        var overlay = $('soltaOverlay');
        var contador = 0;
        document.addEventListener('dragenter', function (e) {
            e.preventDefault();
            if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') !== -1) {
                contador++;
                overlay.classList.add('ativo');
            }
        });
        document.addEventListener('dragleave', function (e) {
            e.preventDefault();
            contador = Math.max(0, contador - 1);
            if (!contador) overlay.classList.remove('ativo');
        });
        document.addEventListener('dragover', function (e) { e.preventDefault(); });
        document.addEventListener('drop', function (e) {
            e.preventDefault();
            contador = 0;
            overlay.classList.remove('ativo');
            if (e.dataTransfer && e.dataTransfer.files.length) uploadFiles(e.dataTransfer.files);
        });
    }

    /* ------------------------------------------------------ menu Novo */

    function initMenuNovo() {
        var menu = $('menuNovo');
        function abrir(x, y) {
            menu.classList.add('aberto');
            menu.style.left = Math.min(x, window.innerWidth - 220) + 'px';
            menu.style.top = Math.min(y, window.innerHeight - 120) + 'px';
        }
        $('btnNovo').addEventListener('click', function (e) {
            e.stopPropagation();
            var r = this.getBoundingClientRect();
            abrir(r.left, r.bottom + 6);
        });
        $('fab').addEventListener('click', function (e) {
            e.stopPropagation();
            abrir(window.innerWidth - 230, window.innerHeight - 160);
        });
        $('menuUpload').addEventListener('click', function () { fecharMenusCtx(); $('fileInput').click(); });
        $('menuFoto').addEventListener('click', function () { fecharMenusCtx(); $('cameraInput').click(); });
        $('menuPasta').addEventListener('click', function () { fecharMenusCtx(); createFolder(); });
        document.addEventListener('click', fecharMenusCtx);
        window.addEventListener('resize', fecharMenusCtx);
        window.addEventListener('scroll', fecharMenusCtx, true);
    }

    /* ------------------------------------- barra inferior + gestos (mobile) */

    function setNavInferior(view) {
        $('bnavDrive').className = view === 'drive' ? 'ativo' : '';
        $('bnavRecentes').className = view === 'recent' ? 'ativo' : '';
    }

    function initMobile() {
        $('cameraInput').addEventListener('change', function () { uploadFiles(this.files); this.value = ''; });

        $('bnavDrive').addEventListener('click', function () { navigate(state.path); });
        $('bnavRecentes').addEventListener('click', function () { $('navRecentes').click(); });
        $('bnavNovo').addEventListener('click', function (e) { e.stopPropagation(); $('fab').click(); });
        $('bnavBuscar').addEventListener('click', function () {
            window.scrollTo({ top: 0, behavior: 'smooth' });
            $('searchInput').focus();
        });
        $('bnavMenu').addEventListener('click', function (e) { e.stopPropagation(); fecharMenusCtx(); abrirSheetMenu(); });

        // fecha sheets tocando no fundo escuro
        ['actionSheet', 'menuSheet'].forEach(function (id) {
            $(id).addEventListener('click', function (e) { if (e.target === this) this.classList.remove('aberto'); });
        });

        // puxar para atualizar
        var y0 = null, puxou = false;
        document.addEventListener('touchstart', function (e) {
            y0 = (window.scrollY === 0 && !modalAberto()) ? e.touches[0].clientY : null;
            puxou = false;
        }, { passive: true });
        document.addEventListener('touchmove', function (e) {
            if (y0 === null || puxou) return;
            if (e.touches[0].clientY - y0 > 80) {
                puxou = true;
                $('puxarInfo').classList.add('ativo');
                state.signature = '';
                loadList(true);
                setTimeout(function () { $('puxarInfo').classList.remove('ativo'); }, 900);
            }
        }, { passive: true });
    }

    /* --------------------------------------------------------- preview */

    var imgState = { zoom: 1, rotation: 0 };

    function openPreview(item, type) {
        var body = $('previewBody');
        $('previewTitle').textContent = item.name;
        body.replaceChildren();
        $('imgControls').style.display = type === 'image' ? '' : 'none';
        imgState = { zoom: 1, rotation: 0 };

        var url = fileUrl(item.path, true);
        if (type === 'image') {
            var img = document.createElement('img');
            // abre na hora com a versão de 800px e troca pelo original só depois
            // que ele terminar de baixar (sem tela branca esperando 4 MB)
            img.src = thumbUrl(item.path, 800);
            img.id = 'previewImg';
            body.appendChild(img);
            var cheia = new Image();
            cheia.onload = function () { img.src = url; };
            cheia.src = url;
        } else if (type === 'pdf') {
            var wrap = document.createElement('div');
            wrap.className = 'pdf-wrap';
            var frame = document.createElement('iframe');
            frame.src = url + '#view=FitH';
            frame.setAttribute('title', item.name);
            wrap.appendChild(frame);
            // iOS/Safari mostra so a 1a pagina dentro de iframe: oferece abrir inteiro
            var abrir = document.createElement('a');
            abrir.className = 'pdf-abrir';
            abrir.href = url;
            abrir.target = '_blank';
            abrir.rel = 'noopener';
            abrir.textContent = 'Abrir PDF em nova aba';
            wrap.appendChild(abrir);
            body.appendChild(wrap);
        } else if (type === 'video') {
            var video = document.createElement('video');
            video.src = url;
            video.controls = true;
            body.appendChild(video);
        } else if (type === 'audio') {
            var audio = document.createElement('audio');
            audio.src = url;
            audio.controls = true;
            body.appendChild(audio);
        } else if (type === 'text') {
            var pre = el('pre', '', 'Carregando...');
            body.appendChild(pre);
            fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) {
                pre.textContent = t.length > 200000 ? t.slice(0, 200000) + '\n\n[... truncado ...]' : t;
            }).catch(function () { pre.textContent = 'Erro ao carregar.'; });
        }
        $('previewModal').classList.add('aberto');
    }

    function applyImgTransform() {
        var img = $('previewImg');
        if (img) img.style.transform = 'scale(' + imgState.zoom + ') rotate(' + imgState.rotation + 'deg)';
    }

    function initPreview() {
        $('closePreview').addEventListener('click', function () { $('previewModal').classList.remove('aberto'); });
        $('previewModal').addEventListener('click', function (e) { if (e.target === this) this.classList.remove('aberto'); });
        $('zoomIn').addEventListener('click', function () { imgState.zoom = Math.min(imgState.zoom + 0.25, 4); applyImgTransform(); });
        $('zoomOut').addEventListener('click', function () { imgState.zoom = Math.max(imgState.zoom - 0.25, 0.25); applyImgTransform(); });
        $('rotateBtn').addEventListener('click', function () { imgState.rotation = (imgState.rotation + 90) % 360; applyImgTransform(); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                Array.prototype.forEach.call(document.querySelectorAll('.modal.aberto'), function (m) { m.classList.remove('aberto'); });
                fecharMenusCtx();
            }
        });
    }

    /* ----------------------------------------------------------- share */

    var shareDuration = '24h';

    function openShare(item) {
        state.shareTarget = item;
        $('shareFileName').textContent = item.name;
        $('shareStep1').style.display = '';
        $('shareStep2').style.display = 'none';
        $('shareModal').classList.add('aberto');
    }

    function initShare() {
        Array.prototype.forEach.call(document.querySelectorAll('.duracoes .pill'), function (btn) {
            btn.addEventListener('click', function () {
                shareDuration = btn.dataset.dur;
                Array.prototype.forEach.call(document.querySelectorAll('.duracoes .pill'), function (b) { b.classList.remove('ativo'); });
                btn.classList.add('ativo');
            });
        });
        $('shareCreate').addEventListener('click', function () {
            var fd = new FormData();
            fd.append('target', state.shareTarget.path);
            fd.append('duration', shareDuration);
            api('share', { method: 'POST', form: fd }).then(function (r) {
                if (!r.ok) { flash(r.error || 'Erro ao gerar link.', false); return; }
                $('shareUrl').value = r.url;
                $('shareExpiry').textContent = 'Válido até ' + formatDate(r.expires);
                $('shareStep1').style.display = 'none';
                $('shareStep2').style.display = '';
            });
        });
        $('shareCopy').addEventListener('click', function () {
            var input = $('shareUrl');
            input.select();
            (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.reject())
                .catch(function () { document.execCommand('copy'); });
            flash('Link copiado!', true);
        });
        $('shareClose').addEventListener('click', function () { $('shareModal').classList.remove('aberto'); });
    }

    /* ----------------------------------------------------- troca senha */

    function initPasswd() {
        $('btnPasswd').addEventListener('click', function () { $('passwdModal').classList.add('aberto'); });
        $('passwdClose').addEventListener('click', function () { $('passwdModal').classList.remove('aberto'); });
        $('passwdForm').addEventListener('submit', function (e) {
            e.preventDefault();
            var fd = new FormData();
            fd.append('current', $('passwdCurrent').value);
            fd.append('new', $('passwdNew').value);
            api('passwd', { method: 'POST', form: fd }).then(function (r) {
                if (r.ok) {
                    flash('Senha alterada com sucesso.', true);
                    $('passwdModal').classList.remove('aberto');
                    $('passwdCurrent').value = '';
                    $('passwdNew').value = '';
                } else {
                    flash(r.error || 'Erro ao alterar a senha.', false);
                }
            });
        });
    }

    /* -------------------------------------------------- sidebar mobile */

    function initSidebar() {
        function fechar() {
            $('sidebar').classList.remove('aberta');
            $('sidebarOverlay').classList.remove('aberto');
        }
        $('btnMenu').addEventListener('click', function (e) {
            e.stopPropagation();
            $('sidebar').classList.add('aberta');
            $('sidebarOverlay').classList.add('aberto');
        });
        $('sidebarOverlay').addEventListener('click', fechar);
        $('navDrive').addEventListener('click', function () { fechar(); navigate(state.path); });
        $('navRecentes').addEventListener('click', function () {
            fechar();
            state.view = 'recent';
            state.search = '';
            state.signature = '';
            $('searchInput').value = '';
            setNav('recent');
            loadList();
        });
    }

    /* ------------------------------------------- tempo real (polling) */

    function initTempoReal() {
        setInterval(function () {
            if (document.hidden) return;          // pausa em aba oculta
            if (modalAberto()) return;            // nunca por baixo de modal
            if (state.uploading > 0) return;      // não disputa com upload
            loadList(true);
        }, 5000);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden && !modalAberto()) loadList(true);
        });
    }

    /* ------------------------------------------------------------- PWA */

    function initPWA() {
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('sw.js').catch(function () { /* sem PWA, segue normal */ });
        }
    }

    /* ------------------------------------------------------------ init */

    document.addEventListener('DOMContentLoaded', function () {
        initDarkMode();
        initPWA();
        initLogin();
        if (!window.DRIVE.logged) return;

        $('avatar').title = window.DRIVE.user.nome || window.DRIVE.user.username;
        $('btnSair').addEventListener('click', function () {
            api('logout', { method: 'POST' }).then(function () { location.reload(); });
        });
        $('sortSelect').addEventListener('change', function () { state.sort = this.value; render(); });
        $('searchInput').addEventListener('input', function () { state.search = this.value; render(); });
        $('viewToggle').addEventListener('click', function () {
            state.layout = state.layout === 'grade' ? 'lista' : 'grade';
            localStorage.setItem('layout', state.layout);
            render();
        });
        Array.prototype.forEach.call(document.querySelectorAll('#filterBar .pill'), function (btn) {
            btn.addEventListener('click', function () {
                state.filter = btn.dataset.filter;
                Array.prototype.forEach.call(document.querySelectorAll('#filterBar .pill'), function (b) { b.classList.remove('ativo'); });
                btn.classList.add('ativo');
                render();
            });
        });

        initSidebar();
        initMenuNovo();
        initMobile();
        initUploadUI();
        initPreview();
        initShare();
        initPasswd();
        initTempoReal();
        loadList();
    });
})();
