document.addEventListener('DOMContentLoaded', function () {
    const book = document.querySelector('.stamp-book');
    if (!book) {
        return;
    }

    const slots = Array.from(book.querySelectorAll('.stamp-slot'));
    const select = document.getElementById('stampFilterSelect');
    const checkbox = document.getElementById('stampPerformedOnlyCheckbox');
    const doneEl = document.getElementById('stampSummaryDone');
    const totalEl = document.getElementById('stampSummaryTotal');
    const barFillEl = document.getElementById('stampSummaryBarFill');
    const percentageEl = document.getElementById('stampSummaryPercentage');
    const noMatchEl = document.getElementById('stampFilterNoMatch');
    const summary = document.querySelector('.stamp-summary');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let swapTimer = null;

    slots.forEach(function (slot) {
        const titleEl = slot.querySelector('.stamp-slot-title');
        slot._titleEl = titleEl;
        // _defaultTitle は長押しで選んだ表記（選んでいなければ曲名）、_baseTitle は元の曲名
        slot._baseTitle = slot.dataset.baseTitle || (titleEl ? titleEl.textContent : '');
        slot._trackTitles = slot.dataset.trackTitles ? JSON.parse(slot.dataset.trackTitles) : {};
        // 長押しで選べるバージョン（シングル・アルバムの表記とライブで演奏した表記。[title_key => 表記]）
        slot._versions = slot.dataset.versions ? JSON.parse(slot.dataset.versions) : {};
        slot._defaultTitle = (slot.dataset.titleKey && slot._versions[slot.dataset.titleKey]) || slot._baseTitle;
        // 長押しで選んだバージョン（複数。元の曲名は ""）。テーマの枠は、盤の表記がこのどれかなら付ける
        slot._titleKeys = slot.dataset.titleKeys ? JSON.parse(slot.dataset.titleKeys) : [];
        slot._trackOrders = slot.dataset.trackOrders ? JSON.parse(slot.dataset.trackOrders) : {};
    });

    // 並べ替え（右上のアイコンに重ねたブラウザ標準のセレクト）。''：Release Date（元の並び）、'heard'：First heard、'most-heard'：Most heard、
    // 'last-heard'：Last heard、'most-performed'：Most Performed、'last-performed'：Last Performed。元の並び以外は ?sort=… で URL に残す
    const sortButton = document.getElementById('stampSortButton');
    const sortSelect = document.getElementById('stampSortSelect');
    const sortModes = ['', 'heard', 'most-heard', 'last-heard', 'most-performed', 'last-performed'];
    let sortMode = '';

    // 小さい順（asc）・大きい順（desc）に比べる。値が無い曲（聴いていない・演奏されていない）はうしろ
    function compareBy(read, desc) {
        return function (a, b) {
            const x = read(a);
            const y = read(b);
            if (x === y) return 0;
            if (x === null) return 1;
            if (y === null) return -1;
            return (x < y ? -1 : 1) * (desc ? -1 : 1);
        };
    }
    const sorters = {
        // 初めて聴いた順
        'heard': compareBy(function (s) { return s.dataset.heardOrder || null; }, false),
        // 聴いた回数の多い順（同じ回数なら最後に聴いた日の新しい順）
        'most-heard': function (a, b) {
            const count = compareBy(function (s) { return Number(s.dataset.heardCount) || null; }, true)(a, b);
            return count || compareBy(function (s) { return s.dataset.lastHeard || null; }, true)(a, b);
        },
        // 最後に聴いた日の新しい順
        'last-heard': compareBy(function (s) { return s.dataset.lastHeard || null; }, true),
        // アーティストがライブで演奏した回数（ツアーの数）の多い順（同じ回数なら最後に演奏した日の新しい順）
        'most-performed': function (a, b) {
            const count = compareBy(function (s) { return Number(s.dataset.performedCount) || null; }, true)(a, b);
            return count || compareBy(function (s) { return s.dataset.performedLast || null; }, true)(a, b);
        },
        // アーティストが最後にライブで演奏した日の新しい順
        'last-performed': compareBy(function (s) { return s.dataset.performedLast || null; }, true),
    };

    // 並べ替えを選んでいるときはその順（同じ値の曲は元の並びのまま）。
    // 元の並びのときは、アルバム絞り込み時はそのアルバムの曲順、シングル絞り込み時は発売順、それ以外は元の並び順
    function orderedSlots(key) {
        const ordered = slots.slice();
        if (sorters[sortMode]) {
            ordered.sort(sorters[sortMode]);
        } else if (key) {
            ordered.sort(function (a, b) {
                return (a._trackOrders[key] || Infinity) - (b._trackOrders[key] || Infinity);
            });
        }
        return ordered;
    }

    // Release Date 以外で並べたときに出す、そのとき聴いた（演奏した）表記（Most は、いちばん多く聴いた・演奏した表記）。
    // [並べ替え => [記録があるかの data, 表記の data]]
    const sortTitles = {
        'heard': ['heardOrder', 'heardFirstTitle'],
        'most-heard': ['heardOrder', 'heardMostTitle'],
        'last-heard': ['lastHeard', 'heardLastTitle'],
        'most-performed': ['performedLast', 'performedMostTitle'],
        'last-performed': ['performedLast', 'performedLastTitle'],
    };

    // 上の並べ替えのときは、そのときの表記（絞り込みより先）。
    // Release Date のときは、シングル・アルバムで絞り込んだらその盤の表記（無ければ元の曲名）、テーマで絞り込んだら長押しで選んだ表記、
    // それ以外は元の曲名
    // 記号の違いだけの表記（「’」と「'」、「～」と「〜」など）は同じ表記とみなす
    function sameVersionKey(title) {
        return String(title || '').replace(/[’‘]/g, "'").replace(/[“”]/g, '"').replace(/～/g, '〜');
    }

    // 選んだバージョンの表記（選んでいなければ、タイトルに出している表記だけ）
    function selectedTitles(slot) {
        const titles = (slot._titleKeys || []).map(function (k) { return k ? slot._versions[k] : slot._baseTitle; }).filter(Boolean);
        if (titles.indexOf(slot._defaultTitle) === -1) {
            titles.push(slot._defaultTitle);
        }
        return titles.map(sameVersionKey);
    }

    function applyTitles(key) {
        const sortTitle = sortTitles[sortMode] || null;
        const discKey = key === 'single' || key.indexOf('album-') === 0;
        const themeKey = key.indexOf('color:') === 0;
        slots.forEach(function (slot) {
            if (slot._titleEl) {
                let title = discKey ? (slot._trackTitles[key] || slot._baseTitle) : (themeKey ? slot._defaultTitle : slot._baseTitle);
                // テーマで絞り込んだときは、並べ替えにかかわらず長押しで選んだバージョン
                if (sortTitle && !themeKey && slot.dataset[sortTitle[0]]) {
                    title = slot.dataset[sortTitle[1]] || slot._baseTitle;
                }
                slot._titleEl.textContent = title;
                // テーマの枠の色は、盤の表記・聴いた（演奏した）ときの表記が長押しで選んだバージョンのどれでもないときは付けない
                slot.classList.toggle('is-other-version', (discKey || !!sortTitle) && selectedTitles(slot).indexOf(sameVersionKey(title)) === -1);
                // 曲名と違う表記で出しているときは、楽曲ページもその表記で絞り込んだ状態で開く
                const url = new URL(slot._titleEl.href, window.location.href);
                if (title !== slot._baseTitle) {
                    url.searchParams.set('title', title);
                } else {
                    url.searchParams.delete('title');
                }
                slot._titleEl.href = url.toString();
            }
        });
    }

    function matches(slot, key, performedOnly) {
        if (performedOnly && slot.dataset.neverPerformed === '1') {
            return false;
        }
        // Completed: 聴いた曲だけ
        if (key === 'completed') {
            return slot.dataset.done === '1';
        }
        // Incompleted: まだ聴いていない曲だけ
        if (key === 'incompleted') {
            return slot.dataset.done !== '1';
        }
        // Unperformed: ライブで一度も演奏されていない曲だけ
        if (key === 'unperformed') {
            return slot.dataset.neverPerformed === '1';
        }
        // 自分で付けた色（マイページのスタンプ帳）
        if (key.indexOf('color:') === 0) {
            return slot.dataset.colorId === key.slice(6);
        }
        return !key || slot.dataset.filterKeys.split(' ').includes(key);
    }

    function updateSummary(visibleSlots) {
        const total = visibleSlots.length;
        const done = visibleSlots.filter(function (slot) { return slot.dataset.done === '1'; }).length;
        const percentage = total > 0 ? Math.round((done / total) * 1000) / 10 : 0;
        doneEl.textContent = done;
        totalEl.textContent = total;
        barFillEl.style.width = percentage + '%';
        percentageEl.textContent = percentage + '% complete';

        const complete = total > 0 && done === total;
        summary.classList.toggle('is-complete', complete);
        const old = summary.querySelector('.stamp-sparkles');
        if (old) {
            old.remove();
        }
        if (complete && !reduceMotion) {
            sparkle();
        }
    }

    // 100%の間は星をきらめかせ続ける（各星の開始をずらして常にどこかが光るようにする）
    function sparkle() {
        const layer = document.createElement('div');
        layer.className = 'stamp-sparkles';
        for (let i = 0; i < 18; i++) {
            const star = document.createElement('span');
            star.className = 'stamp-sparkle';
            star.style.left = (4 + Math.random() * 92) + '%';
            star.style.top = (4 + Math.random() * 80) + '%';
            star.style.setProperty('--size', (8 + Math.random() * 14) + 'px');
            star.style.animationDelay = (0.5 + Math.random() * 2.4) + 's';
            layer.appendChild(star);
        }
        summary.appendChild(layer);
    }

    function showSlots(visibleSlots, animate, key) {
        // 曲名の表記はテーマの絞り込みでも変わるので、並び順の key ではなく絞り込みそのもので決める
        applyTitles(select ? select.value : '');
        const visibleSet = new Set(visibleSlots);
        const ordered = orderedSlots(key);
        ordered.forEach(function (slot) { book.appendChild(slot); });
        // 「No songs match this filter.」は台紙の中の最後に置いておく
        if (noMatchEl && noMatchEl.parentNode === book) {
            book.appendChild(noMatchEl);
        }
        let order = 0;
        ordered.forEach(function (slot) {
            const show = visibleSet.has(slot);
            slot.hidden = !show;
            slot.classList.remove('is-filter-in');
            if (show && animate) {
                // 件数が多いときに最後の方が出るまで待たされないよう、遅延は頭打ちにする
                slot.style.animationDelay = Math.min(order++, 24) * 40 + 'ms';
                void slot.offsetWidth;
                slot.classList.add('is-filter-in');
            }
        });
        if (noMatchEl) {
            noMatchEl.hidden = visibleSlots.length > 0;
        }
        // Hanko の表の見出し（印・タイトル）は、絞り込んで1曲も無いときは出さない
        const hankoHead = book.querySelector('.stamp-hanko-head');
        if (hankoHead) {
            hankoHead.hidden = visibleSlots.length === 0;
        }
        if (animate) {
            replayStamps();
        }
    }

    // 絞り込み・「演奏曲のみ」・Stamp／Hanko を切り替えたときも、済みスタンプを押し直す（押す動きは _stamp_book_script）
    function replayStamps() {
        if (!reduceMotion) {
            book.dispatchEvent(new CustomEvent('stampbook:replay'));
        }
    }

    function apply(animate) {
        const key = select ? select.value : '';
        // 並び順・曲名の表記の切り替えはアルバム／シングルのときだけ（Completed・Incompleted は元の並びのまま）
        const orderKey = key === 'completed' || key === 'incompleted' || key === 'unperformed' || key.indexOf('color:') === 0 ? '' : key;
        // Unperformed（演奏されていない曲だけ）のときは「演奏曲のみ」は意味がないので出さず、効かせない（チェックはそのまま残す）
        const toggleLabel = checkbox ? checkbox.closest('label') : null;
        if (toggleLabel) {
            toggleLabel.hidden = key === 'unperformed';
        }
        const performedOnly = checkbox && key !== 'unperformed' ? checkbox.checked : false;
        const visibleSlots = slots.filter(function (slot) { return matches(slot, key, performedOnly); });
        // 色で絞り込んだときは、スタンプ帳の枠をその色にする
        const option = select ? select.options[select.selectedIndex] : null;
        const tint = key.indexOf('color:') === 0 && option ? option.dataset.color : '';
        book.classList.toggle('is-color-filtered', !!tint);
        // 絞り込んだときは、台紙の上の段に絞り込みの名前を出す
        const filterTitle = document.getElementById('stampBookFilterTitle');
        if (filterTitle) {
            const titled = !!key && !!option;
            book.classList.toggle('is-filter-titled', titled);
            filterTitle.hidden = !titled;
            filterTitle.textContent = '';
            if (titled) {
                // アルバムで絞り込んだときは、見出しをタップするとアルバムのページへ
                const label = option.textContent.trim();
                if (option.dataset.url) {
                    const link = document.createElement('a');
                    link.href = option.dataset.url;
                    link.className = 'stamp-book-filter-title-link';
                    link.textContent = label;
                    filterTitle.appendChild(link);
                } else {
                    filterTitle.textContent = label;
                }
            }
        }
        if (tint) {
            book.style.setProperty('--stamp-book-tint', tint);
        } else {
            book.style.removeProperty('--stamp-book-tint');
        }
        updateSummary(visibleSlots);

        clearTimeout(swapTimer);
        if (!animate || reduceMotion) {
            book.classList.remove('is-filtering');
            showSlots(visibleSlots, false, orderKey);
            return;
        }

        book.classList.add('is-filtering');
        swapTimer = setTimeout(function () {
            showSlots(visibleSlots, true, orderKey);
            book.classList.remove('is-filtering');
        }, 180);
    }

    // 絞り込みを URL（?filter=…&performed=1）にも出し、その URL を開いたら同じ絞り込みで開く
    function syncUrl() {
        try {
            const url = new URL(window.location.href);
            if (select && select.value) {
                // テーマ（色）の絞り込みは、URL では「theme:ID」と出す（中の値は color:ID のまま）
                url.searchParams.set('filter', select.value.replace(/^color:/, 'theme:'));
            } else {
                url.searchParams.delete('filter');
            }
            if (checkbox && checkbox.checked) {
                url.searchParams.set('performed', '1');
            } else {
                url.searchParams.delete('performed');
            }
            if (sortMode) {
                url.searchParams.set('sort', sortMode);
            } else {
                url.searchParams.delete('sort');
            }
            history.replaceState(history.state, '', url.toString());
        } catch (e) {
            // URL を変えられなくても、絞り込み自体は動かす
        }
    }

    const params = new URLSearchParams(window.location.search);
    // 前の URL の「color:ID」も開けるようにする
    const filterParam = (params.get('filter') || '').replace(/^theme:/, 'color:');
    if (select && filterParam && Array.from(select.options).some(function (o) { return o.value === filterParam; })) {
        select.value = filterParam;
    }
    if (checkbox && params.has('performed')) {
        checkbox.checked = params.get('performed') === '1';
    }

    // 見た目の切り替え（Stamps／Hanko）。台紙に is-hanko を付けるだけなので、絞り込みはそのまま。?view=hanko で URL に残す
    const viewButtons = Array.from(document.querySelectorAll('[data-stamp-view]'));
    function showView(view, updateUrl) {
        book.classList.toggle('is-hanko', view === 'hanko');
        viewButtons.forEach(function (b) { b.classList.toggle('is-active', b.dataset.stampView === view); });
        if (!updateUrl) {
            return;
        }
        replayStamps();
        try {
            const url = new URL(window.location.href);
            if (view === 'hanko') {
                url.searchParams.set('view', 'hanko');
            } else {
                url.searchParams.delete('view');
            }
            history.replaceState(history.state, '', url.toString());
        } catch (e) {
            // URL を変えられなくても、見た目の切り替え自体は動かす
        }
    }
    viewButtons.forEach(function (b) {
        b.addEventListener('click', function () { showView(b.dataset.stampView, true); });
    });
    if (params.get('view') === 'hanko') {
        showView('hanko', false);
    }

    // タブの「アーティスト」：選んだアーティストのスタンプ帳を開く（Hanko を開いていたら、その先も Hanko で開く）。
    // テーマ・状態（Completed・Incompleted など）の絞り込み、演奏曲のみ、並べ替えもそのまま。シングル・アルバムの絞り込みはアーティストごとなので外す
    const artistSelect = document.getElementById('stampArtistSelect');
    if (artistSelect) {
        artistSelect.addEventListener('change', function () {
            if (!artistSelect.value) {
                return;
            }
            const url = new URL(artistSelect.value, window.location.href);
            if (book.classList.contains('is-hanko')) {
                url.searchParams.set('view', 'hanko');
            }
            const current = new URL(window.location.href).searchParams;
            const filter = current.get('filter') || '';
            if (filter && filter !== 'single' && filter.indexOf('album-') !== 0) {
                url.searchParams.set('filter', filter);
            }
            ['performed', 'sort'].forEach(function (name) {
                if (current.get(name)) {
                    url.searchParams.set(name, current.get(name));
                }
            });
            window.location.href = url.toString();
        });
    }

    // 長押しで曲名の表記を選んだとき（_stamp_book_script から呼ぶ）
    // titleKeys：選んだバージョン（渡したときだけ変える）
    window.stampBookSetTitle = function (slot, titleKey, titleKeys) {
        slot.dataset.titleKey = titleKey || '';
        if (Array.isArray(titleKeys)) {
            slot._titleKeys = titleKeys.slice();
            slot.dataset.titleKeys = JSON.stringify(titleKeys);
        }
        slot._defaultTitle = (titleKey && slot._versions[titleKey]) || slot._baseTitle;
        applyTitles(select ? select.value : '');
    };

    if (select) {
        select.addEventListener('change', function () { apply(true); syncUrl(); });
    }
    if (checkbox) {
        checkbox.addEventListener('change', function () { apply(true); syncUrl(); });
    }

    function setSortMode(mode) {
        sortMode = sortModes.includes(mode) ? mode : '';
        if (sortButton) {
            // 元の並び以外のときは、アイコンを色付きにする
            sortButton.classList.toggle('is-active', sortMode !== '');
        }
        if (sortSelect) {
            sortSelect.value = sortMode;
        }
    }
    if (sortSelect) {
        sortSelect.addEventListener('change', function () {
            setSortMode(sortSelect.value);
            apply(true);
            syncUrl();
        });
    }
    setSortMode(params.get('sort') || '');

    // 戻る操作でブラウザがセレクト・チェックの状態を復元した場合も表示と集計を合わせる
    apply(false);
});
