<?php

namespace App\Services;

use App\Factories\WorkspaceMailerFactory;
use App\Models\WorkspaceMailSetting;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Mail\Mailer;
use RuntimeException;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

/** 建立獨立 SMTP 傳輸並檢查目的網路與 TLS。 */
class WorkspaceSmtp
{
    /**
     * 注入此用例所需的穩定協作者, 執行期身分由方法參數提供。
     *
     * @param  Repository  $config  執行環境設定
     * @param  WorkspaceMailerFactory  $mailers  工作空間專用 mailer 工廠
     */
    public function __construct(private Repository $config, private WorkspaceMailerFactory $mailers) {}

    /**
     * 解析並檢查 SMTP 目的位址, 拒絕不允許的網路範圍。
     *
     * @param  string  $host  SMTP 主機
     * @return string
     */
    public function destination(string $host): string
    {
        if (! preg_match('/^[A-Za-z0-9.:-]{1,253}$/D', $host)) {
            throw new RuntimeException('SMTP_HOST_REJECTED');
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : array_values(array_filter(array_merge(
            array_column(dns_get_record($host, DNS_A) ?: [], 'ip'), array_column(dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'))));
        if ($ips === []) {
            throw new RuntimeException('SMTP_HOST_REJECTED');
        }
        foreach ($ips as $ip) {
            if (! in_array($this->config->get('app.env'), ['local', 'testing'], true) && ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('SMTP_HOST_REJECTED');
            }
            if ((! in_array($this->config->get('app.env'), ['local', 'testing'], true) && str_contains($ip, ':') && ! preg_match('/^[23]/i', $ip))
                || str_starts_with(strtolower($ip), '::ffff:')) {
                throw new RuntimeException('SMTP_HOST_REJECTED');
            }
        }

        return $ips[0];
    }

    /**
     * 建立獨立郵件傳輸, 固定解析後位址並保留 TLS 驗證。
     *
     * @param  WorkspaceMailSetting  $setting  郵件設定
     * @return Mailer
     */
    public function mailer(WorkspaceMailSetting $setting): Mailer
    {
        if ($setting->encryption === 'none' && ! in_array($this->config->get('app.env'), ['local', 'testing'], true)) {
            throw new RuntimeException('SMTP_TLS_REQUIRED');
        }
        $ip = $this->destination($setting->host);
        $mailer = $this->mailers->make(['transport' => 'smtp', 'scheme' => $setting->encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => $setting->host, 'port' => $setting->port, 'username' => $setting->username, 'password' => $setting->password,
            'timeout' => 5]);
        $transport = $mailer->getSymfonyTransport();
        $transport->setAutoTls($setting->encryption === 'tls');
        $transport->setRequireTls($setting->encryption === 'tls');
        $stream = $transport->getStream();
        if (! $stream instanceof SocketStream) {
            throw new RuntimeException('SMTP_CONFIGURATION_INVALID');
        }
        $stream->setHost(str_contains($ip, ':') ? '['.$ip.']' : $ip);
        $stream->setStreamOptions(['ssl' => ['peer_name' => $setting->host, 'verify_peer' => true, 'verify_peer_name' => true]]);

        return $mailer;
    }

    /**
     * 驗證 SMTP 連線與認證, 不送出信件。
     *
     * @param  WorkspaceMailSetting  $setting  郵件設定
     * @return void
     */
    public function test(WorkspaceMailSetting $setting): void
    {
        $transport = $this->mailer($setting)->getSymfonyTransport();
        try {
            $transport->start();
        } finally {
            $transport->stop();
        }
    }
}
