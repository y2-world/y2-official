<?php

namespace App\Support;

use App\Models\ExternalUser;
use App\Models\PushSubscription;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

// ブラウザの通知（Web Push）を送る。送り先はその人が「ブラウザ通知」をオンにしたブラウザ（PushSubscription）。
// 送れなかった送り先のうち、もう使えないもの（404・410）は消す。鍵が無ければ何もしない
class PushNotifier
{
    // $userIds：送る人。$title・$body：通知の文、$url：押したときに開くページ、$image：通知に出す写真（無ければ null）、
    // $type：通知の種類（ExternalUser::PUSH_TYPES。設定でその種類を OFF にした人には送らない）、
    // $noticeKey：ベルのお知らせの key（押して開いたら、そのお知らせを「読んだ」にする。開くページに ?notice= を付ける）
    public static function send(array $userIds, string $title, string $body, string $url, ?string $image = null, ?string $type = null, ?string $noticeKey = null): int
    {
        if ($noticeKey) {
            $url .= (str_contains($url, '?') ? '&' : '?') . 'notice=' . rawurlencode($noticeKey);
        }
        if ($type && $userIds) {
            $userIds = ExternalUser::whereIn('id', array_unique($userIds))->get(['id', 'push_off'])
                ->reject(fn ($user) => in_array($type, $user->push_off ?? [], true))->pluck('id')->all();
        }
        $config = config('services.webpush');
        if (!$userIds || empty($config['public_key']) || empty($config['private_key'])) {
            return 0;
        }
        $subscriptions = PushSubscription::whereIn('external_user_id', array_unique($userIds))->get();
        if ($subscriptions->isEmpty()) {
            return 0;
        }
        $webPush = new WebPush(['VAPID' => ['subject' => $config['subject'], 'publicKey' => $config['public_key'], 'privateKey' => $config['private_key']]]);
        $payload = json_encode(array_filter(['title' => $title, 'body' => $body, 'url' => $url, 'image' => $image]), JSON_UNESCAPED_UNICODE);
        foreach ($subscriptions as $sub) {
            $webPush->queueNotification(Subscription::create(['endpoint' => $sub->endpoint, 'keys' => ['p256dh' => $sub->p256dh, 'auth' => $sub->auth]]), $payload);
        }
        $sent = 0;
        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) {
                $sent++;
            } elseif ($report->isSubscriptionExpired()) {
                PushSubscription::where('endpoint_hash', PushSubscription::hashOf($report->getEndpoint()))->delete();
            } else {
                Log::warning('Web Push を送れなかった: ' . $report->getReason());
            }
        }

        return $sent;
    }
}
