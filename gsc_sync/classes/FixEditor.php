<?php
/**
 * Lets the audit change the SEO title and meta description of products, categories and content pages,
 * keeping the previous value so every change can be undone. Uses PrestaShop's own classes to save, so hooks
 * (sitemap notice to Google) and caches behave as when editing in the back office.
 */
class FixEditor
{
    const TYPES = ['product', 'category', 'cms'];
    const FIELDS = ['meta_title' => FixAdvisor::TITLE_FIELD_MAX, 'meta_description' => FixAdvisor::DESC_FIELD_MAX, 'description' => CategoryText::MAX_LEN];

    private $context;

    public function __construct(Context $context)
    {
        $this->context = $context;
    }

    private function lang(): int
    {
        return (int) Configuration::get('PS_LANG_DEFAULT');
    }

    private function shop(): int
    {
        return (int) $this->context->shop->id;
    }

    /** Link to the edit page in the back office, or '' when it cannot be built on this PrestaShop version. */
    public function adminUrl(string $type, int $id): string
    {
        $routes = [
            'product' => [['admin_product_form', ['id' => $id]], ['admin_products_edit', ['productId' => $id]]],
            'category' => [['admin_categories_edit', ['categoryId' => $id]]],
            'cms' => [['admin_cms_pages_edit', ['cmsPageId' => $id]]],
        ];
        $controller = ['product' => 'AdminProducts', 'category' => 'AdminCategories', 'cms' => 'AdminCmsContent'];
        $legacy = ['product' => ['id_product' => $id, 'updateproduct' => 1], 'category' => ['id_category' => $id, 'updatecategory' => 1], 'cms' => ['id_cms' => $id, 'updatecms' => 1]];
        if (!isset($routes[$type])) {
            return '';
        }
        foreach ($routes[$type] as list($route, $params)) {
            try {
                $url = (string) $this->context->link->getAdminLink($controller[$type], true, ['route' => $route] + $params);
                if ($url !== '') {
                    return $url;
                }
            } catch (Throwable $e) {
                // this route does not exist in this PrestaShop version: try the next one
            }
        }
        try {
            return (string) $this->context->link->getAdminLink($controller[$type], true, [], $legacy[$type]);
        } catch (Throwable $e) {
            return '';
        }
    }

    /** Current texts of the given ids: type => id => [name, meta_title, meta_description, short, long]. */
    private function currentRows(array $idsByType): array
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        $lang = $this->lang();
        $shop = $this->shop();
        $out = [];
        $sql = [
            'product' => "SELECT id_product AS id, name, meta_title, meta_description, description_short AS short, description AS long_text FROM {$p}product_lang WHERE id_lang = $lang AND id_shop = $shop AND id_product IN (%s)",
            'category' => "SELECT id_category AS id, name, meta_title, meta_description, '' AS short, description AS long_text FROM {$p}category_lang WHERE id_lang = $lang AND id_shop = $shop AND id_category IN (%s)",
            'cms' => "SELECT id_cms AS id, meta_title AS name, meta_title, meta_description, '' AS short, content AS long_text FROM {$p}cms_lang WHERE id_lang = $lang AND id_shop = $shop AND id_cms IN (%s)",
        ];
        foreach ($idsByType as $type => $ids) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
            if (!$ids || !isset($sql[$type])) {
                continue;
            }
            foreach ($db->executeS(sprintf($sql[$type], implode(',', $ids))) ?: [] as $r) {
                $out[$type][(int) $r['id']] = ['name' => (string) $r['name'], 'meta_title' => (string) $r['meta_title'], 'meta_description' => (string) $r['meta_description'],
                    'short' => (string) $r['short'], 'long' => (string) $r['long_text']];
            }
        }
        return $out;
    }

    /** Pages changed since the report was made (type:id => true), to show «guardado». */
    private function savedSince(string $generated): array
    {
        $out = [];
        try {
            foreach (Db::getInstance()->executeS('SELECT DISTINCT type, id_object FROM `' . _DB_PREFIX_ . "gsc_sync_fix` WHERE undone = 0 AND date_add >= '" . pSQL($generated) . ":00'") ?: [] as $r) {
                $out[$r['type'] . ':' . $r['id_object']] = true;
            }
        } catch (Throwable $e) {
            // history table not there yet
        }
        return $out;
    }

    /** Adds to every item: edit_url, and for text findings a «fix» with the current texts and the draft. */
    public function annotate(array $findings, string $generated): array
    {
        $need = [];
        foreach ($findings as $f) {
            if (!FixAdvisor::editable($f['code'])) {
                continue;
            }
            foreach ($f['items'] as $it) {
                if (!empty($it['type']) && !empty($it['id']) && in_array($it['type'], self::TYPES, true)) {
                    $need[$it['type']][] = (int) $it['id'];
                }
            }
        }
        foreach ($findings as $f) {
            if ($f['code'] === 'category_thin_content') {
                foreach ($f['items'] as $it) {
                    if (($it['type'] ?? '') === 'category' && !empty($it['id'])) {
                        $need['category'][] = (int) $it['id'];
                    }
                }
            }
        }
        $rows = $this->currentRows($need);
        $saved = $this->savedSince($generated);
        $shop = (string) Configuration::get('PS_SHOP_NAME');
        $urls = [];
        foreach ($findings as &$f) {
            foreach ($f['items'] as &$it) {
                if (empty($it['type']) || empty($it['id']) || !in_array($it['type'], self::TYPES, true)) {
                    continue;
                }
                $k = $it['type'] . ':' . $it['id'];
                if ($f['code'] === 'category_thin_content' && $it['type'] === 'category' && isset($rows['category'][(int) $it['id']])) {
                    $row = $rows['category'][(int) $it['id']];
                    $it['edit_url'] = $this->adminUrl('category', (int) $it['id']);
                    $it['text'] = ['id' => (int) $it['id'], 'current' => $row['long'], 'saved' => isset($saved[$k]),
                        'draft' => CategoryText::draft(['name' => $row['name'], 'shop' => $shop] + $this->categoryFacts((int) $it['id']))];
                    continue;
                }
                if (!isset($urls[$k])) {
                    $urls[$k] = $this->adminUrl($it['type'], (int) $it['id']);
                }
                $it['edit_url'] = $urls[$k];
                $row = $rows[$it['type']][(int) $it['id']] ?? null;
                if ($row && FixAdvisor::editable($f['code'])) {
                    $draft = FixAdvisor::propose($f['code'], $row, ['shop' => $shop, 'query' => (string) ($it['query'] ?? '')]);
                    if ($draft) {
                        $it['fix'] = ['type' => $it['type'], 'id' => (int) $it['id'], 'code' => $f['code'], 'current_title' => $row['meta_title'], 'current_description' => $row['meta_description'],
                            'name' => $row['name'], 'title' => $draft['meta_title'], 'description' => $draft['meta_description'], 'why' => $draft['why'], 'tips' => $draft['tips'], 'saved' => isset($saved[$k])];
                    }
                }
            }
            unset($it);
        }
        unset($f);
        return $findings;
    }

    /** Real facts about a category for its text draft: active products, most frequent brands, subcategories. */
    public function categoryFacts(int $id): array
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        $lang = $this->lang();
        $shop = $this->shop();
        $count = (int) $db->getValue("SELECT COUNT(DISTINCT cp.id_product) FROM {$p}category_product cp JOIN {$p}product_shop ps ON ps.id_product = cp.id_product AND ps.id_shop = $shop AND ps.active = 1 WHERE cp.id_category = " . (int) $id);
        $brands = [];
        foreach ($db->executeS("SELECT m.name, COUNT(*) AS n FROM {$p}category_product cp JOIN {$p}product_shop ps ON ps.id_product = cp.id_product AND ps.id_shop = $shop AND ps.active = 1
            JOIN {$p}product p ON p.id_product = cp.id_product JOIN {$p}manufacturer m ON m.id_manufacturer = p.id_manufacturer
            WHERE cp.id_category = " . (int) $id . ' GROUP BY m.id_manufacturer ORDER BY n DESC LIMIT 5') ?: [] as $r) {
            $brands[] = (string) $r['name'];
        }
        $subs = [];
        foreach ($db->executeS("SELECT cl.name FROM {$p}category c JOIN {$p}category_lang cl ON cl.id_category = c.id_category AND cl.id_lang = $lang AND cl.id_shop = $shop
            WHERE c.id_parent = " . (int) $id . ' AND c.active = 1 ORDER BY c.position LIMIT 6') ?: [] as $r) {
            $subs[] = (string) $r['name'];
        }
        return ['count' => $count, 'brands' => $brands, 'subcategories' => $subs];
    }

    /** Saves the descriptive text of a category (HTML); the previous one is kept for undoing. @return array [bool ok, string message] */
    public function saveText(int $id, string $html): array
    {
        $html = CategoryText::sanitize($html);
        if (CategoryText::hasPlaceholders($html)) {
            return [false, 'Quedan marcas «[COMPLETAR …]» en el texto: sustitúyelas por tu texto antes de guardar (nada se ha guardado).'];
        }
        if (CategoryText::words($html) < 60) {
            return [false, 'El texto es demasiado corto (menos de 60 palabras). Una categoría necesita entre 100 y 300 para que Google la entienda.'];
        }
        $o = $this->load('category', $id);
        if (!$o) {
            return [false, 'La categoría #' . $id . ' ya no existe.'];
        }
        $lang = $this->lang();
        $old = (string) (is_array($o->description) ? ($o->description[$lang] ?? '') : $o->description);
        if ($old === $html) {
            return [true, 'No había nada que cambiar: el texto es igual al actual.'];
        }
        $arr = is_array($o->description) ? $o->description : [];
        $arr[$lang] = $html;
        $o->description = $arr;
        try {
            if (!$o->update()) {
                return [false, 'PrestaShop no pudo guardar el texto. Edítalo desde la ficha de la categoría.'];
            }
        } catch (Throwable $e) {
            return [false, 'PrestaShop rechazó el cambio: ' . $e->getMessage()];
        }
        Db::getInstance()->insert('gsc_sync_fix', ['type' => 'category', 'id_object' => $id, 'id_lang' => $lang, 'field' => 'description',
            'old_value' => pSQL($old, true), 'new_value' => pSQL($html, true), 'code' => 'category_thin_content', 'undone' => 0, 'date_add' => date('Y-m-d H:i:s')]);
        return [true, 'Texto de la categoría guardado. Se puede deshacer en «Cambios aplicados».'];
    }

    private function load(string $type, int $id)
    {
        $classes = ['product' => 'Product', 'category' => 'Category', 'cms' => 'CMS'];
        $o = new $classes[$type]($id);
        return $o && !empty($o->id) ? $o : null;
    }

    /** @return array [bool ok, string message] */
    public function save(string $type, int $id, string $title, string $description, string $code): array
    {
        if (!in_array($type, self::TYPES, true) || $id <= 0) {
            return [false, 'No se reconoce la página que se quiere cambiar.'];
        }
        $new = ['meta_title' => FixAdvisor::sanitize($title, self::FIELDS['meta_title']), 'meta_description' => FixAdvisor::sanitize($description, self::FIELDS['meta_description'])];
        $o = $this->load($type, $id);
        if (!$o) {
            return [false, 'La página #' . $id . ' ya no existe.'];
        }
        $lang = $this->lang();
        $changes = [];
        foreach ($new as $field => $value) {
            $old = (string) (is_array($o->{$field}) ? ($o->{$field}[$lang] ?? '') : $o->{$field});
            if ($old !== $value) {
                $changes[$field] = [$old, $value];
                $arr = is_array($o->{$field}) ? $o->$field : [];
                $arr[$lang] = $value;
                $o->{$field} = $arr;
            }
        }
        if (!$changes) {
            return [true, 'No había nada que cambiar: los textos son iguales a los actuales.'];
        }
        try {
            if (!$o->update()) {
                return [false, 'PrestaShop no pudo guardar el cambio. Edítalo desde su ficha en el administrador.'];
            }
        } catch (Throwable $e) {
            return [false, 'PrestaShop rechazó el cambio: ' . $e->getMessage()];
        }
        foreach ($changes as $field => $pair) {
            Db::getInstance()->insert('gsc_sync_fix', ['type' => pSQL($type), 'id_object' => $id, 'id_lang' => $lang, 'field' => pSQL($field),
                'old_value' => pSQL($pair[0], true), 'new_value' => pSQL($pair[1], true), 'code' => pSQL(substr($code, 0, 40)), 'undone' => 0, 'date_add' => date('Y-m-d H:i:s')]);
        }
        return [true, 'Guardado en la tienda (' . implode(' y ', array_map(function ($f) { return $f === 'meta_title' ? 'título SEO' : 'meta descripción'; }, array_keys($changes)))
            . '). Se puede deshacer en «Cambios aplicados». Google tarda unos días en mostrar el cambio.'];
    }

    /** @return array [bool ok, string message] */
    public function undo(int $idFix): array
    {
        $r = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'gsc_sync_fix` WHERE id_fix = ' . (int) $idFix);
        if (!$r) {
            return [false, 'No se encuentra ese cambio.'];
        }
        if ((int) $r['undone']) {
            return [true, 'Ese cambio ya estaba deshecho.'];
        }
        $o = in_array($r['type'], self::TYPES, true) ? $this->load($r['type'], (int) $r['id_object']) : null;
        if (!$o || !in_array($r['field'], array_keys(self::FIELDS), true)) {
            return [false, 'La página ya no existe.'];
        }
        $field = $r['field'];
        $lang = (int) $r['id_lang'];
        $current = (string) (is_array($o->{$field}) ? ($o->{$field}[$lang] ?? '') : $o->{$field});
        if ($current !== (string) $r['new_value']) {
            return [false, 'El texto se cambió después desde otro sitio, así que no se restaura para no pisar ese cambio. Edítalo en PrestaShop.'];
        }
        $arr = is_array($o->{$field}) ? $o->$field : [];
        $arr[$lang] = (string) $r['old_value'];
        $o->{$field} = $arr;
        try {
            if (!$o->update()) {
                return [false, 'PrestaShop no pudo restaurar el texto.'];
            }
        } catch (Throwable $e) {
            return [false, 'PrestaShop rechazó restaurar el texto: ' . $e->getMessage()];
        }
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'gsc_sync_fix` SET undone = 1 WHERE id_fix = ' . (int) $idFix);
        return [true, 'Texto anterior restaurado.'];
    }

    public function history(int $limit = 20): array
    {
        try {
            return Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'gsc_sync_fix` ORDER BY id_fix DESC LIMIT ' . (int) $limit) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}
