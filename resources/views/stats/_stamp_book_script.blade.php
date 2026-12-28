{{-- スタンプ帳のタップ・押す演出・長押しの枠の色選び（Yukiとマイページで共通） --}}
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.js-stamp-tap').forEach(function (frame) {
        // 長押し（0.5秒）で枠の色を選ぶ（編集できる人だけ）。指が動いたらスクロールとみなしてやめる
        let pressTimer = null;
        let pressStart = null;
        let longPressed = false;
        function cancelPress() {
            clearTimeout(pressTimer);
            pressTimer = null;
        }
        if (document.getElementById('stampDecoPickModal')) {
            frame.addEventListener('pointerdown', function (e) {
                longPressed = false;
                pressStart = { x: e.clientX, y: e.clientY };
                cancelPress();
                pressTimer = setTimeout(function () {
                    longPressed = true;
                    pressTimer = null;
                    openStampPicker(frame.closest('.stamp-slot'));
                }, 500);
            });
            frame.addEventListener('pointermove', function (e) {
                if (pressTimer && pressStart && Math.hypot(e.clientX - pressStart.x, e.clientY - pressStart.y) > 10) {
                    cancelPress();
                }
            });
            ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (type) {
                frame.addEventListener(type, cancelPress);
            });
            // 長押しで出るメニュー（コピーなど）は出さない
            frame.addEventListener('contextmenu', function (e) { e.preventDefault(); });
        }
        frame.addEventListener('click', function () {
            // 長押しの後の指を離したときのクリックでは押す演出をしない
            if (longPressed) {
                longPressed = false;
                return;
            }
            // スタンプをいったん消して押し直す。重ねたマスは、何もない状態から聴いた順にぽんぽんと押し直す
            const laterMarks = Array.prototype.slice.call(frame.querySelectorAll('.stamp-mark.is-stamp-in'));
            function restamp() {
                laterMarks.forEach(function (mark) { mark.classList.remove('is-restamp', 'is-fading'); });
                frame.classList.remove('is-tapped');
                // リフローを挟んで再度クラスを付与し、同じアニメーションを連打でも毎回再生させる
                void frame.offsetWidth;
                frame.classList.add('is-tapped');
                laterMarks.forEach(function (mark) { mark.classList.add('is-restamp'); });
            }
            // Hanko は、はんこをすっと薄くしてから押し直す（いきなり消えないように）
            if (frame.closest('.stamp-book.is-hanko') && laterMarks.length) {
                clearTimeout(frame._hankoFadeTimer);
                laterMarks.forEach(function (mark) { mark.classList.remove('is-restamp'); mark.classList.add('is-fading'); });
                frame._hankoFadeTimer = setTimeout(restamp, 200);
                return;
            }
            restamp();
        });
        frame.addEventListener('animationend', function (e) {
            // スタンプを重ねたマスは押した数だけ押す。最後に押す（いちばん上の）はんこの動きが終わるまで待つ
            const marks = frame.querySelectorAll('.stamp-mark');
            if (e.target !== frame && marks.length > 1 && e.target !== marks[marks.length - 1]) {
                return;
            }
            frame.classList.remove('is-tapped');
        });
    });

    // 済みスタンプは、スクロールして画面に入ってきた瞬間にパコンと押す
    // 上下どちらへスクロールしても押す：画面からすっかり出たスタンプは押す前に戻し、また入ってきたらもう一度押す
    // 見張るのはマス（枠）。スタンプ自体を見張ると、重ねるスタンプ（FES など）は押す前の大きさでずらして置かれ、
    // 枠からはみ出した分が見えない扱いになって 0.4 に届かず、押されないことがあった
    const stampObserver = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            const marks = entry.target.querySelectorAll('.stamp-mark');
            if (entry.isIntersecting && entry.intersectionRatio >= 0.4) {
                marks.forEach(function (mark) { mark.classList.add('is-stamp-in'); });
            } else if (!entry.isIntersecting) {
                marks.forEach(function (mark) { mark.classList.remove('is-stamp-in', 'is-restamp'); });
            }
        });
    }, { threshold: [0, 0.4] });

    document.querySelectorAll('.stamp-slot.is-stamped .stamp-slot-frame').forEach(function (frame) {
        stampObserver.observe(frame);
    });

    // 絞り込みなどで出し直したときは、押す前に戻して、画面に入ったらもう一度押す
    const stampBook = document.querySelector('.stamp-book');
    if (stampBook) {
        stampBook.addEventListener('stampbook:replay', function () {
            document.querySelectorAll('.stamp-slot.is-stamped .stamp-slot-frame').forEach(function (frame) {
                stampObserver.unobserve(frame);
                frame.querySelectorAll('.stamp-mark').forEach(function (mark) { mark.classList.remove('is-stamp-in'); });
            });
            // 押す前の形に戻ったのを描いてから見張る（すぐ見張ると、戻らずに終わることがある）
            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    document.querySelectorAll('.stamp-slot.is-stamped .stamp-slot-frame').forEach(function (frame) {
                        stampObserver.observe(frame);
                    });
                });
            });
        });
    }

    // ---- 枠の色とタイトル（編集できる人だけ） ----
    const editModal = document.getElementById('stampDecoEditModal');
    const pickModal = document.getElementById('stampDecoPickModal');
    let pickingSlot = null;

    // ふわっと出して、ふわっと消す
    // 長押しで開いたとき、指を離したときのクリックが、開いたばかりの画面の指の下の選択肢に当たらないよう、
    // 開いたあとに画面の中で新しく押されたクリックだけを受け付ける
    function openModal(modal) {
        modal._freshPress = false;
        modal.classList.remove('is-closing');
        modal.hidden = false;
        document.body.classList.add('stamp-deco-open');
    }
    function closeModal(modal) {
        if (modal.hidden || modal.classList.contains('is-closing')) {
            return;
        }
        modal.classList.add('is-closing');
        setTimeout(function () {
            modal.hidden = true;
            modal.classList.remove('is-closing');
            document.body.classList.remove('stamp-deco-open');
        }, 180);
    }

    function openStampPicker(slot) {
        if (!pickModal || !slot) {
            return;
        }
        const hasThemes = !!pickModal.querySelector('.js-stamp-deco-choice[data-color-id]:not([data-color-id=""])');
        // バージョン（選んだバージョンは、テーマのタイトルと、シングル・アルバムで絞り込んだときの枠に使うので、どの絞り込みでも選べる）
        const titleOptions = stampTitleOptions(slot);
        // テーマがまだ無く、曲名も選べないときは、テーマを作る画面を開く
        if (!hasThemes && titleOptions.length < 2) {
            openModal(editModal);
            return;
        }
        pickingSlot = slot;
        document.getElementById('stampDecoPickTitle').textContent = slot._baseTitle || '';
        // 曲名の選択肢（2つ以上あるときだけ）
        const titleSection = document.getElementById('stampTitlePickSection');
        const titleChoices = document.getElementById('stampTitleChoices');
        titleChoices.innerHTML = '';
        // バージョンは複数選べる（押すたびに選ぶ・外す）。選んだものの右の星で、タイトルに出すものを選ぶ（塗りつぶしの星がタイトル）
        titleOptions.forEach(function (option) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'stamp-deco-choice stamp-title-choice js-stamp-title-choice';
            button.dataset.titleKey = option.key;
            button.dataset.title = option.title;
            const text = document.createElement('span');
            text.className = 'stamp-title-choice-text';
            text.textContent = option.title;
            const star = document.createElement('span');
            star.className = 'stamp-title-main js-stamp-title-main';
            star.setAttribute('role', 'button');
            star.setAttribute('aria-label', 'タイトルにする');
            star.innerHTML = '<i class="fa-regular fa-star"></i>';
            button.appendChild(text);
            button.appendChild(star);
            titleChoices.appendChild(button);
        });
        markTitleChoices(slot);
        titleSection.hidden = titleOptions.length < 2;
        // テーマは、曲名と並べるときだけ見出しを付ける。テーマが無いときは出さない
        document.getElementById('stampThemePickLabel').hidden = titleOptions.length < 2 || !hasThemes;
        document.getElementById('stampThemeChoices').hidden = !hasThemes;
        pickModal.querySelectorAll('.js-stamp-deco-choice').forEach(function (choice) {
            choice.classList.toggle('is-current', choice.dataset.colorId === slot.dataset.colorId);
        });
        openModal(pickModal);
    }
    window.openStampPicker = openStampPicker;

    // バージョンの選択肢に、選んでいるもの（is-current）とタイトルに出すもの（is-main）の印を付ける。
    // まとめた表記のほうを選んで保存してあることもあるので、表記で比べる。何も選んでいなければ、タイトルに出している表記だけ選んでいる
    function markTitleChoices(slot) {
        const selected = (slot._titleKeys || []).map(function (k) { return sameVersionKey(k ? slot._versions[k] : slot._baseTitle); });
        const main = sameVersionKey(slot._defaultTitle);
        if (selected.indexOf(main) === -1) {
            selected.push(main);
        }
        document.querySelectorAll('#stampTitleChoices .js-stamp-title-choice').forEach(function (choice) {
            const title = sameVersionKey(choice.dataset.title);
            const isMain = title === main;
            choice.classList.toggle('is-current', selected.indexOf(title) !== -1);
            choice.classList.toggle('is-main', isMain);
            choice.querySelector('.js-stamp-title-main').innerHTML = isMain ? '<i class="fa-solid fa-star"></i>' : '<i class="fa-regular fa-star"></i>';
        });
    }

    // 記号の違いだけの表記（「’」と「'」、「～」と「〜」など。iPhone と Mac で入力が変わる）は同じ表記とみなす
    function sameVersionKey(title) {
        return String(title || '').replace(/[’‘]/g, "'").replace(/[“”]/g, '"').replace(/～/g, '〜');
    }

    // バージョンの選択肢：元の曲名と、シングル・アルバムでの違う表記（カップリングも）、ライブで演奏した表記。
    // 同じ表記は1つにまとめ、先に出てきた書き方（元の曲名 → 盤 → ライブの順）で出す
    function stampTitleOptions(slot) {
        const options = [{ key: '', title: slot._baseTitle || '' }];
        Object.keys(slot._versions || {}).forEach(function (key) {
            const title = slot._versions[key];
            if (!title || options.some(function (o) { return sameVersionKey(o.title) === sameVersionKey(title); })) {
                return;
            }
            options.push({ key: key, title: title });
        });
        return options;
    }

    function saveStampMark(slot, changes) {
        return fetch(@json($decoMarkUrl ?? ''), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify(Object.assign({ song_id: Number(slot.dataset.songId) }, changes)),
        }).then(function (res) {
            if (!res.ok) {
                throw new Error('save failed');
            }
        });
    }

    [editModal, pickModal].forEach(function (modal) {
        if (!modal) {
            return;
        }
        ['pointerdown', 'keydown'].forEach(function (type) {
            modal.addEventListener(type, function () {
                modal._freshPress = true;
            });
        });
        // 押し始めが開く前のクリックは、ここで止める（選択肢・閉じる・背景のどれにも届かない）
        modal.addEventListener('click', function (e) {
            if (!modal._freshPress) {
                e.stopImmediatePropagation();
                e.preventDefault();
            }
        }, true);
        modal.addEventListener('click', function (e) {
            if (e.target === modal || e.target.closest('.js-stamp-deco-close')) {
                closeModal(modal);
            }
        });
    });
    // ブラウザバックで戻ったとき、ページが開いたときの状態のまま出てくる（bfcache）ことがあるので、ページを離れるときと戻ったときに閉じておく
    function resetModals() {
        [editModal, pickModal].forEach(function (modal) {
            if (modal) {
                modal.hidden = true;
                modal.classList.remove('is-closing');
            }
        });
        document.body.classList.remove('stamp-deco-open');
    }
    window.addEventListener('pagehide', resetModals);
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            resetModals();
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            [editModal, pickModal].forEach(function (modal) { if (modal && !modal.hidden) closeModal(modal); });
        }
    });

    const editButton = document.getElementById('stampDecoEditButton');
    if (editButton && editModal) {
        editButton.addEventListener('click', function () { openModal(editModal); });

        const rows = document.getElementById('stampDecoRows');
        document.getElementById('stampDecoAdd').addEventListener('click', function () {
            rows.appendChild(document.getElementById('stampDecoRowTemplate').content.cloneNode(true));
            rows.lastElementChild.querySelector('[data-field="label"]').focus();
        });
        rows.addEventListener('click', function (e) {
            const remove = e.target.closest('.js-stamp-deco-remove');
            if (remove) {
                const item = remove.closest('.stamp-deco-item');
                // 保存してあるテーマ・名前を入れたテーマは、消す前に確かめる（保存すると、そのテーマを付けたスタンプの枠の色も外れる）。
                // 追加したばかりの空の行は、そのまま消す
                const saved = (item.querySelector('[data-field="id"]') || {}).value;
                const label = item.querySelector('[data-field="label"]').value.trim();
                if ((saved || label) && !window.confirm((label ? '「' + label + '」を' : '') + '削除しますか？')) {
                    return;
                }
                item.remove();
                return;
            }
            // 色の丸をクリックしたらパレットを出す（もう一度で閉じる）
            const current = e.target.closest('.js-stamp-deco-current');
            if (current) {
                const palette = current.closest('.stamp-deco-item').querySelector('.stamp-deco-palette');
                rows.querySelectorAll('.stamp-deco-palette').forEach(function (other) {
                    if (other !== palette) other.hidden = true;
                });
                palette.hidden = !palette.hidden;
                return;
            }
            const swatch = e.target.closest('.js-stamp-deco-swatch');
            if (swatch) {
                const item = swatch.closest('.stamp-deco-item');
                item.querySelector('[data-field="color"]').value = swatch.dataset.color;
                item.querySelector('.stamp-deco-current').style.background = swatch.dataset.color;
                item.querySelector('.stamp-deco-current').dataset.color = swatch.dataset.color;
                item.querySelectorAll('.js-stamp-deco-swatch').forEach(function (other) {
                    other.classList.toggle('is-selected', other === swatch);
                });
                swatch.closest('.stamp-deco-palette').hidden = true;
            }
        });
        // 送る直前に行の順に colors[i][...] の名前を付ける（並び順もこの順で保存）
        document.getElementById('stampDecoEditForm').addEventListener('submit', function () {
            rows.querySelectorAll('.stamp-deco-item').forEach(function (row, i) {
                row.querySelectorAll('[data-field]').forEach(function (input) {
                    input.name = 'colors[' + i + '][' + input.dataset.field + ']';
                });
            });
        });
    }

    if (pickModal) {
        // バージョンを押したとき：押したバージョンを選ぶ・外す。星を押したときは、そのバージョンをタイトルにする（選んでいなければ選ぶ）。
        // 選んだらすぐ保存し、画面は閉じない（続けてほかのバージョンも選べる）
        pickModal.addEventListener('click', function (e) {
            const choice = e.target.closest('.js-stamp-title-choice');
            if (!choice || !pickingSlot) {
                return;
            }
            const slot = pickingSlot;
            const choices = Array.from(pickModal.querySelectorAll('.js-stamp-title-choice'));
            const toMain = !!e.target.closest('.js-stamp-title-main');
            const selected = choices.filter(function (c) { return c.classList.contains('is-current'); });
            let mainChoice = choices.find(function (c) { return c.classList.contains('is-main'); });
            let next;
            if (toMain) {
                next = selected.indexOf(choice) === -1 ? selected.concat([choice]) : selected;
                mainChoice = choice;
            } else if (selected.indexOf(choice) === -1) {
                next = selected.concat([choice]);
            } else {
                next = selected.filter(function (c) { return c !== choice; });
                // タイトルにしていたバージョンを外したら、残りの最初をタイトルに（全部外したら元の曲名）
                if (choice === mainChoice) {
                    mainChoice = next[0] || null;
                }
            }
            const titleKey = mainChoice ? mainChoice.dataset.titleKey : '';
            const titleKeys = next.map(function (c) { return c.dataset.titleKey; });
            const before = { titleKey: slot.dataset.titleKey || '', titleKeys: (slot._titleKeys || []).slice() };
            window.stampBookSetTitle(slot, titleKey, titleKeys);
            markTitleChoices(slot);
            saveStampMark(slot, { title_key: titleKey || null, title_keys: titleKeys }).catch(function () {
                window.stampBookSetTitle(slot, before.titleKey, before.titleKeys);
                markTitleChoices(slot);
                alert('保存できませんでした');
            });
        });
        pickModal.addEventListener('click', function (e) {
            const choice = e.target.closest('.js-stamp-deco-choice');
            if (!choice || !pickingSlot) {
                return;
            }
            const slot = pickingSlot;
            // 選んでいるテーマをもう一度押したときは、テーマを外す（「なし」の選択肢は置かない）
            const removing = choice.classList.contains('is-current');
            const colorId = removing ? '' : choice.dataset.colorId;
            // 選択中の色付けを、前に選んでいたものから今選んだものへ移す（外すときは何も選んでいない形に。少し見せてから閉じる）
            const choices = Array.from(pickModal.querySelectorAll('.js-stamp-deco-choice'));
            const previous = choices.find(function (c) { return c.classList.contains('is-current'); });
            choices.forEach(function (c) { c.classList.toggle('is-current', !removing && c === choice); });
            const shownAt = Date.now();
            saveStampMark(slot, { color_id: colorId ? Number(colorId) : null }).then(function () {
                slot.dataset.colorId = colorId;
                if (colorId) {
                    slot.style.setProperty('--stamp-deco', choice.dataset.color);
                } else {
                    slot.style.removeProperty('--stamp-deco');
                }
                setTimeout(function () { closeModal(pickModal); }, Math.max(0, 350 - (Date.now() - shownAt)));
                // 色で絞り込み中なら表示を合わせる
                const select = document.getElementById('stampFilterSelect');
                if (select && select.value.indexOf('color:') === 0) {
                    select.dispatchEvent(new Event('change'));
                }
            }).catch(function () {
                choices.forEach(function (c) { c.classList.toggle('is-current', c === previous); });
                alert('保存できませんでした');
            });
        });
    }

});
</script>
