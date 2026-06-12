<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * M10-5: Hide HPP from kasir role.
 *
 * Strips purchase_price, buy_price, hpp, hpp_at_sale, last_purchase_price,
 * and cost_price from JSON responses when the authenticated user is kasir.
 * Super admin and gudang see full data.
 */
class HideHpp
{
    /**
     * HPP-related keys that must be stripped for kasir.
     */
    protected array $hppKeys = [
        'purchase_price',
        'buy_price',
        'hpp',
        'hpp_at_sale',
        'last_purchase_price',
        'cost_price',
        'harga_beli',
        'harga_modal',
        'hpp_per_unit',
        'total_hpp',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Only strip for kasir role
        if (! $request->user() || ! $request->user()->isKasir()) {
            return $response;
        }

        // Only process JSON responses
        $content = $response->getContent();
        if (empty($content)) {
            return $response;
        }

        $decoded = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $response;
        }

        $sanitized = $this->stripHpp($decoded);

        $response->setContent(json_encode($sanitized, JSON_UNESCAPED_UNICODE));

        return $response;
    }

    /**
     * Recursively strip HPP keys from an array.
     */
    protected function stripHpp(mixed $data): mixed
    {
        if (is_array($data)) {
            // If sequential array, recurse into each element
            if (array_is_list($data)) {
                return array_map(fn ($item) => $this->stripHpp($item), $data);
            }

            // Associative array — remove HPP keys, recurse into values
            foreach ($this->hppKeys as $key) {
                unset($data[$key]);
            }
            foreach ($data as $k => $v) {
                $data[$k] = $this->stripHpp($v);
            }
            return $data;
        }

        return $data;
    }
}
