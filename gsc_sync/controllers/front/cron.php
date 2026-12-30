<?php
/** Weekly report, called by the hosting cron: /index.php?fc=module&module=gsc_sync&controller=cron&token=... */
class Gsc_SyncCronModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        header('Content-Type: text/plain; charset=UTF-8');
        header('X-Robots-Tag: noindex');
        $token = (string) Configuration::get('GSC_CRON_TOKEN');
        if ($token === '' || !hash_equals($token, (string) Tools::getValue('token'))) {
            header('HTTP/1.1 403 Forbidden');
            echo 'Forbidden';
            exit;
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        try {
            Configuration::updateValue('GSC_LAST_CRON', time());
            echo $this->module->runScheduledReport();
        } catch (Throwable $e) {
            header('HTTP/1.1 500 Internal Server Error');
            echo 'Error: ' . $e->getMessage();
        }
        exit;
    }
}
