// ブラウザの通知（Web Push）を受け取る。押すとそのページを開く（開いているタブがあればそこで）
self.addEventListener('push', function (event) {
    var data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = { title: 'Yuki Official', body: event.data ? event.data.text() : '' }; }
    event.waitUntil(Promise.all([
        self.registration.showNotification(data.title || 'Yuki Official', {
            body: data.body || '',
            icon: '/images/icon-192.png',
            badge: '/images/icon-192.png',
            // 写真（投稿・同じ公演に参加）。出せるかはブラウザ・端末による
            image: data.image || undefined,
            data: { url: data.url || '/mypage' }
        }),
        // 開いている My Page に知らせて、ベルの件数をすぐ取り直してもらう
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
            list.forEach(function (client) { client.postMessage({ type: 'push' }); });
        })
    ]));
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    var url = new URL(event.notification.data && event.notification.data.url || '/mypage', self.location.origin).href;
    event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
        for (var i = 0; i < list.length; i++) {
            if ('focus' in list[i] && 'navigate' in list[i]) {
                return list[i].navigate(url).then(function (c) { return c && c.focus(); });
            }
        }
        return clients.openWindow(url);
    }));
});
