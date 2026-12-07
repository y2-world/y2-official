{{-- Yuki's Setlists の一覧の Posted（Live Type のプルダウン。マイページに投稿した公演だけ。ログインしているときだけ）。
     Posted で開いている間（?posted=1）は、ほかの Yuki's Setlists の一覧へのリンク・プルダウンにも ?posted=1 を引き継ぐ。
     Live Type の All / Live / Fes（data-no-posted）は引き継がない（選ぶと Posted を外す） --}}
@if (\App\Support\YukiSetlistRows::postedOnly())
    @once
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var isList = function (value) {
                    var path = new URL(value, window.location.href).pathname;
                    return /^\/(setlists(\/(artists|years)\/[^\/]+)?|venue)\/?$/.test(path);
                };
                document.querySelectorAll('a[href], option[value]').forEach(function (el) {
                    if (el.hasAttribute('data-no-posted')) return;
                    var value = el.tagName === 'A' ? el.getAttribute('href') : el.value;
                    if (!value || !isList(value)) return;
                    var url = new URL(value, window.location.href);
                    url.searchParams.set('posted', '1');
                    url.searchParams.delete('page');
                    if (el.tagName === 'A') { el.href = url.toString(); } else { el.value = url.toString(); }
                });
            });
        </script>
    @endonce
@endif
