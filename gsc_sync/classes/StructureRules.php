<?php
/** Findings about how pages are reachable inside the shop. Inputs come from SQL queries in SeoAuditor. */
class StructureRules
{
    /** @param array $orphans [[id, name, url]] visible products that belong to no active category; $empty: active categories without products or subcategories */
    public static function analyze(array $orphans, array $empty): array
    {
        $out = [];
        $item = function ($r, $type) { return ['label' => '#' . $r['id'] . ' ' . $r['name'], 'url' => $r['url'], 'type' => $type, 'id' => (int) $r['id']]; };
        if ($orphans) {
            $f = SeoFinding::make('struct_orphan_products', 'medium', 'Productos que no están en ninguna categoría activa',
                'Sin categoría no hay ningún enlace interno que lleve a ellos desde el menú ni los listados: solo se encuentran por el buscador o el sitemap, y Google los valora poco.',
                'Asigna cada producto a una categoría activa (ficha del producto → Asociaciones) o desactívalo si ya no se vende.', array_map(function ($r) use ($item) { return $item($r, 'product'); }, $orphans), false);
            $out[] = $f;
        }
        if ($empty) {
            $out[] = SeoFinding::make('struct_empty_categories', 'medium', 'Categorías activas sin productos',
                'Un listado vacío es una página sin contenido que Google puede tratar como error suave y que decepciona al cliente.',
                'Añade productos, fusiónala con otra categoría (con redirección 301) o desactívala.', array_map(function ($r) use ($item) { return $item($r, 'category'); }, $empty), false);
        }
        return $out;
    }
}
