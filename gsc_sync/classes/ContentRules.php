<?php
/**
 * Content checks over catalogue rows. Each finding carries what is wrong, why it matters and how to fix it.
 * Row: type (product|category|cms), id, name, meta_title, meta_description, short, long, url, images (products only).
 */
class ContentRules
{
    public static function analyze(array $rows): array
    {
        $f = [];
        $add = function (string $code, string $sev, string $title, string $why, string $fix, array $hits) use (&$f) {
            if ($hits) {
                $f[] = SeoFinding::make($code, $sev, $title, $why, $fix, $hits, false);
            }
        };
        $byType = function (string $t) use ($rows) {
            return array_values(array_filter($rows, function ($r) use ($t) { return $r['type'] === $t; }));
        };
        $hit = function ($r) { return ['label' => '#' . $r['id'] . ' ' . $r['name'], 'url' => $r['url'], 'type' => $r['type'], 'id' => (int) $r['id']]; };
        $len = function (string $s): int { return mb_strlen(self::text($s)); };

        $products = $byType('product');
        $categories = $byType('category');
        $cms = $byType('cms');

        $add('product_no_images', 'high', 'Productos sin ninguna imagen',
            'Sin imagen el producto casi no convierte, no sale en Google Imágenes y no puede mostrarse como resultado enriquecido.',
            'Sube al menos una foto de calidad a cada producto (ficha del producto → Imágenes).',
            array_map($hit, array_filter($products, function ($r) { return isset($r['images']) && (int) $r['images'] === 0; })));

        $add('meta_description_missing', 'medium', 'Páginas sin meta descripción',
            'Google inventa el texto que muestra en los resultados y suele elegir uno poco atractivo, lo que baja los clics.',
            'Escribe una meta descripción de 70 a 160 caracteres que resuma la página y anime a hacer clic (pestaña SEO de cada ficha).',
            array_map($hit, array_filter(array_merge($products, $categories, $cms), function ($r) { return trim($r['meta_description']) === ''; })));

        $add('meta_description_length', 'low', 'Meta descripciones demasiado cortas o largas',
            'Menos de 70 caracteres desaprovecha el espacio; más de 160 Google la corta con puntos suspensivos.',
            'Ajusta la meta descripción a entre 70 y 160 caracteres.',
            array_map($hit, array_filter(array_merge($products, $categories, $cms), function ($r) use ($len) {
                $n = $len($r['meta_description']);
                return $n > 0 && ($n < 70 || $n > 160);
            })));

        $eff = function ($r) { return trim($r['meta_title']) !== '' ? $r['meta_title'] : $r['name']; };
        $add('title_length', 'low', 'Títulos SEO demasiado cortos o largos',
            'Google corta los títulos de más de unos 60 caracteres, y uno muy corto no explica de qué trata la página.',
            'Usa títulos de 20 a 60 caracteres con la palabra clave principal al principio.',
            array_map($hit, array_filter(array_merge($products, $categories, $cms), function ($r) use ($eff, $len) {
                $n = $len($eff($r));
                return $n > 0 && ($n < 20 || $n > 60);
            })));

        $groups = [];
        foreach (array_merge($products, $categories, $cms) as $r) {
            $k = mb_strtolower(self::text($eff($r)));
            if ($k !== '') {
                $groups[$k][] = $r;
            }
        }
        // Each item says which title it shares and with how many pages: the names of the pages may differ, the title Google reads does not.
        $dup = [];
        foreach ($groups as $g) {
            if (count($g) > 1) {
                foreach ($g as $r) {
                    $own = trim($r['meta_title']) !== '';
                    $dup[] = $hit($r) + ['detail' => 'Título que ve Google' . ($own ? '' : ' (esta página no tiene título SEO propio y usa su nombre)') . ': «' . self::text($eff($r)) . '» · lo comparten ' . count($g) . ' páginas'];
                }
            }
        }
        $add('title_duplicate', 'high', 'Páginas con el mismo título',
            'Google no lee el nombre de la página sino su «título SEO». Estas páginas tienen exactamente el mismo título SEO (aunque sus nombres sean distintos), '
            . 'así que compiten entre sí por la misma búsqueda y Google no sabe cuál mostrar. Bajo cada página verás el título repetido; las que lo comparten van seguidas.',
            'Dale a cada página un título SEO propio y distinto: «Editar» → «Ver propuesta y editar» sugiere uno (modelo, tamaño, marca…).',
            $dup);

        $descGroups = [];
        foreach (array_merge($products, $categories, $cms) as $r) {
            $k = mb_strtolower(self::text($r['meta_description']));
            if ($k !== '') {
                $descGroups[$k][] = $r;
            }
        }
        $dupD = [];
        foreach ($descGroups as $g) {
            if (count($g) > 1) {
                foreach ($g as $r) {
                    $txt = self::text($r['meta_description']);
                    $dupD[] = $hit($r) + ['detail' => 'Descripción repetida en ' . count($g) . ' páginas: «' . (mb_strlen($txt) > 110 ? mb_substr($txt, 0, 110) . '…' : $txt) . '»'];
                }
            }
        }
        $add('description_duplicate', 'medium', 'Páginas con la misma meta descripción',
            'Descripciones repetidas hacen que los resultados parezcan iguales y reducen los clics. Bajo cada página verás el texto repetido.',
            'Escribe una meta descripción distinta para cada página.',
            $dupD);

        $add('product_thin_content', 'medium', 'Productos con muy poco texto',
            'Una ficha con menos de unas 150 letras da poco que posicionar y se parece a la de otras tiendas que copian el texto del fabricante.',
            'Amplía la descripción con usos, características, compatibilidades y preguntas frecuentes, en palabras propias.',
            array_map($hit, array_filter($products, function ($r) use ($len) { return $len($r['short'] . ' ' . $r['long']) < 150; })));

        $add('category_thin_content', 'medium', 'Categorías sin texto descriptivo',
            'Las categorías son las páginas que más búsquedas genéricas pueden captar y sin texto Google no entiende de qué tratan.',
            'Añade una descripción de 100 a 300 palabras con las palabras clave de la categoría y una guía de compra.',
            array_map($hit, array_filter($categories, function ($r) use ($len) { return $len($r['long']) < 150; })));

        $add('cms_thin_content', 'low', 'Páginas de contenido con muy poco texto',
            'Las páginas con casi nada de texto aportan poco y pueden considerarse de baja calidad.',
            'Amplía el contenido o, si no es útil, desactiva la página.',
            array_map($hit, array_filter($cms, function ($r) use ($len) { return $len($r['long']) < 150; })));

        return $f;
    }

    public static function text(string $html): string
    {
        $t = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $t));
    }
}
