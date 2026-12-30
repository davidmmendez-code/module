<?php
/** Public sitemap: /index.php?fc=module&module=gsc_sync&controller=sitemap */
class Gsc_SyncSitemapModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        header('Content-Type: application/xml; charset=UTF-8');
        header('X-Robots-Tag: noindex');
        echo SitemapBuilder::build($this->module->collectSitemapEntries());
        exit;
    }
}
