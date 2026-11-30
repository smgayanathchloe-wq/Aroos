<?php

namespace App\Invitations;

use App\Models\Guest;
use App\Models\Wedding;
use Carbon\Carbon;

/**
 * The card design format, shared by the editor, print and public pages
 * (all rendered by public/js/invitation-card.js). Positions and sizes are in mm
 * so a printed card matches the screen.
 *
 * { message, background: {color, image, border_color, border_width, border_inset},
 *   elements: [{id, type: text|image|qr|shape, x, y, w, h, rotation, locked, hidden, opacity, ...}],
 *   back: null | {background, elements} }   (optional back side, printed after the front)
 */
class Design
{
    public const FONTS = [
        'Playfair Display', 'Cormorant Garamond', 'Great Vibes', 'Parisienne', 'Dancing Script',
        'Cinzel', 'Lora', 'Montserrat', 'Inter', 'Amiri',
    ];

    public const PLACEHOLDERS = [
        'bride_name', 'groom_name', 'couple', 'guest_name', 'party_count', 'wedding_date',
        'wedding_time', 'venue', 'invitation_message', 'table', 'seats',
    ];

    public const MAX_ELEMENTS = 80;

    /** Google Fonts stylesheet covering every font the editor offers. */
    public static function fontsUrl(): string
    {
        $families = collect(self::FONTS)->map(fn ($f) => 'family='.str_replace(' ', '+', $f).':ital,wght@0,400;0,700;1,400')->join('&');

        return 'https://fonts.googleapis.com/css2?'.$families.'&display=swap';
    }

    /**
     * Normalise untrusted editor input into a safe design. Unknown keys and
     * element types are dropped, numbers clamped, and image sources limited to
     * $imagePrefixes (this wedding's uploads), so a design can never point the
     * renderer at arbitrary URLs.
     */
    public static function sanitize(array $input, float $width, float $height, array $imagePrefixes): array
    {
        $back = is_array($input['back'] ?? null) ? self::side($input['back'], $width, $height, $imagePrefixes) : null;

        return ['message' => self::str($input['message'] ?? '', 1000)] + self::side($input, $width, $height, $imagePrefixes) + ['back' => $back];
    }

    /** One face of the card: background + elements. */
    private static function side(array $input, float $width, float $height, array $imagePrefixes): array
    {
        $bg = (array) ($input['background'] ?? []);
        $design = [
            'background' => [
                'color' => self::color($bg['color'] ?? null, '#ffffff'),
                'image' => self::image($bg['image'] ?? null, $imagePrefixes),
                'border_color' => self::color($bg['border_color'] ?? null, 'transparent'),
                'border_width' => self::num($bg['border_width'] ?? 0, 0, 10),
                'border_inset' => self::num($bg['border_inset'] ?? 0, 0, 40),
            ],
            'elements' => [],
        ];

        foreach (array_slice((array) ($input['elements'] ?? []), 0, self::MAX_ELEMENTS) as $i => $el) {
            if (! is_array($el) || ! in_array($el['type'] ?? null, ['text', 'image', 'qr', 'shape'], true)) {
                continue;
            }
            $base = [
                'id' => preg_match('/^[A-Za-z0-9_-]{1,32}$/', (string) ($el['id'] ?? '')) ? $el['id'] : 'el'.$i,
                'type' => $el['type'],
                'name' => self::str($el['name'] ?? '', 60),
                'x' => self::num($el['x'] ?? 0, -$width, $width * 2),
                'y' => self::num($el['y'] ?? 0, -$height, $height * 2),
                'w' => self::num($el['w'] ?? 20, 1, $width * 2),
                'h' => self::num($el['h'] ?? 10, 0.2, $height * 2),
                'rotation' => self::num($el['rotation'] ?? 0, -180, 180),
                'locked' => (bool) ($el['locked'] ?? false),
                'hidden' => (bool) ($el['hidden'] ?? false),
                'opacity' => self::num($el['opacity'] ?? 1, 0, 1),
            ];
            $design['elements'][] = $base + match ($el['type']) {
                'text' => [
                    'text' => self::str($el['text'] ?? '', 2000),
                    'font' => in_array($el['font'] ?? null, self::FONTS, true) ? $el['font'] : 'Playfair Display',
                    'size' => self::num($el['size'] ?? 12, 4, 200),
                    'color' => self::color($el['color'] ?? null, '#222222'),
                    'align' => in_array($el['align'] ?? null, ['left', 'center', 'right'], true) ? $el['align'] : 'center',
                    'bold' => (bool) ($el['bold'] ?? false),
                    'italic' => (bool) ($el['italic'] ?? false),
                    'upper' => (bool) ($el['upper'] ?? false),
                    'spacing' => self::num($el['spacing'] ?? 0, -0.1, 1),
                    'line' => self::num($el['line'] ?? 1.3, 0.8, 3),
                ],
                'image' => [
                    'src' => self::image($el['src'] ?? null, $imagePrefixes),
                    'fit' => ($el['fit'] ?? '') === 'contain' ? 'contain' : 'cover',
                    'radius' => self::num($el['radius'] ?? 0, 0, 200),
                    'mask' => in_array($el['mask'] ?? null, ['rect', 'circle', 'arch'], true) ? $el['mask'] : 'rect',
                ],
                'qr' => [
                    'color' => self::color($el['color'] ?? null, '#000000'),
                    'bg' => self::color($el['bg'] ?? null, '#ffffff'),
                ],
                'shape' => [
                    'shape' => in_array($el['shape'] ?? null, ['rect', 'ellipse', 'line'], true) ? $el['shape'] : 'rect',
                    'fill' => self::color($el['fill'] ?? null, 'transparent'),
                    'stroke' => self::color($el['stroke'] ?? null, 'transparent'),
                    'stroke_width' => self::num($el['stroke_width'] ?? 0, 0, 20),
                    'radius' => self::num($el['radius'] ?? 0, 0, 200),
                ],
            };
        }

        return $design;
    }

    /** Placeholder values; without a guest, sample values for the editor. */
    public static function values(Wedding $wedding, array $design, ?Guest $guest = null): array
    {
        $date = $wedding->wedding_date ? Carbon::parse($wedding->wedding_date) : null;

        return [
            'bride_name' => (string) $wedding->partner_a,
            'groom_name' => (string) $wedding->partner_b,
            'couple' => $wedding->coupleNames(),
            'guest_name' => $guest ? $guest->fullName() : 'Guest Name',
            'party_count' => (string) ($guest->party_count ?? 2),
            'wedding_date' => $date ? $date->format('l, j F Y') : 'Date to be announced',
            'wedding_time' => $wedding->wedding_time ? Carbon::parse($wedding->wedding_time)->format('H:i') : '',
            'venue' => collect([$wedding->venue_name, $wedding->venue_city])->filter()->join(', '),
            'invitation_message' => (string) ($design['message'] ?? ''),
            'table' => $guest ? ($guest->seatingTable?->name ?? 'TBA') : '5',
            'seats' => $guest ? (string) ($guest->seat_numbers ?: $guest->party_count) : '1-2',
        ];
    }

    private static function str(mixed $v, int $max): string
    {
        return mb_substr(is_scalar($v) ? (string) $v : '', 0, $max);
    }

    private static function num(mixed $v, float $min, float $max): float
    {
        return round(max($min, min($max, is_numeric($v) ? (float) $v : $min)), 2);
    }

    private static function color(mixed $v, string $default): string
    {
        return is_string($v) && ($v === 'transparent' || preg_match('/^#[0-9a-fA-F]{6}$/', $v)) ? strtolower($v) : $default;
    }

    /** Bundled decoration art (flowers, frames, textures), served from public/. */
    public const ASSET_PREFIX = '/invitation-assets/';

    /** Bundled art files for the editor's Decorations panel: [name => url]. */
    public static function assets(): array
    {
        $out = [];
        foreach (glob(public_path('invitation-assets/*.svg')) ?: [] as $file) {
            $out[basename($file, '.svg')] = self::ASSET_PREFIX.basename($file);
        }

        return $out;
    }

    private static function image(mixed $v, array $prefixes): ?string
    {
        if (! is_string($v) || $v === '' || str_contains($v, '..')) {
            return null;
        }
        if (preg_match('~^/invitation-assets/[a-z0-9-]+\.svg$~', $v)) {
            return $v;
        }
        foreach ($prefixes as $p) {
            if (str_starts_with($v, $p)) {
                return $v;
            }
        }

        return null;
    }
}
