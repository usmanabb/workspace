<?php

declare(strict_types=1);

function catalogue_ready(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT id FROM catalog_items LIMIT 1');
        $pdo->query('SELECT id FROM sales_price_lists LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function catalogue_require_ready(PDO $pdo): void
{
    if (catalogue_ready($pdo)) return;
    http_response_code(503);
    head('Catalogue unavailable');
    echo '<section class="card narrow"><h1>Catalogue update required</h1><p>Run the database migrations before using catalogue and pricing.</p></section>';
    foot();
    exit;
}

function catalogue_quote_options(PDO $pdo, bool $includeCost): array
{
    $today = date('Y-m-d');
    $sql = "SELECT i.id,i.item_code,i.name,i.description,i.unit,i.default_cost,
                   pl.id price_list_id,pl.name price_list_name,pl.currency,pli.unit_price
            FROM catalog_items i
            LEFT JOIN sales_price_list_items pli ON pli.catalog_item_id=i.id AND pli.active=1 AND pli.min_quantity=1.000
            LEFT JOIN sales_price_lists pl ON pl.id=pli.price_list_id AND pl.active=1
              AND (pl.valid_from IS NULL OR pl.valid_from<=?) AND (pl.valid_until IS NULL OR pl.valid_until>=?)
            WHERE i.active=1
            ORDER BY i.name,pl.currency,pl.is_default DESC,pl.valid_from DESC,pl.id DESC";
    $q = $pdo->prepare($sql);
    $q->execute([$today, $today]);
    $options = [];
    $seen = [];
    foreach ($q->fetchAll() as $row) {
        $key = $row['id'] . ':' . ($row['currency'] ?? '');
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $option = [
            'id' => (int) $row['id'],
            'code' => $row['item_code'],
            'name' => $row['name'],
            'description' => $row['description'],
            'unit' => $row['unit'],
            'currency' => $row['currency'],
            'price' => $row['unit_price'] === null ? null : (float) $row['unit_price'],
            'price_list' => $row['price_list_name'],
        ];
        if ($includeCost) $option['cost'] = $row['default_cost'] === null ? null : (float) $row['default_cost'];
        $options[] = $option;
    }
    return $options;
}

