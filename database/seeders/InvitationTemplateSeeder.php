<?php

namespace Database\Seeders;

use App\Models\InvitationTemplate;
use Illuminate\Database\Seeder;

/**
 * Starter invitation templates. Safe to re-run: matched by name, so edits
 * made here update the library and super-admin additions are kept.
 * Every template carries the per-guest entrance QR.
 * templates() are hand-placed; moreTemplates() are built from a few layouts
 * (classic, arch, art deco, band, monogram, ticket, square, postcard) with
 * their own palettes and decoration.
 */
class InvitationTemplateSeeder extends Seeder
{
    private int $n = 0;

    public function run(): void
    {
        foreach (array_merge($this->templates(), $this->moreTemplates(), $this->artTemplates()) as $i => $t) {
            InvitationTemplate::updateOrCreate(['name' => $t['name']], $t + ['sort_order' => $i, 'is_active' => true]);
        }
    }

    /** Text element centred across a card of width $w. */
    private function text(float $w, string $text, float $y, float $h, string $font, float $size, string $color, array $extra = []): array
    {
        $pad = $extra['pad'] ?? 12;
        unset($extra['pad']);

        return ['id' => 't'.(++$this->n), 'type' => 'text', 'text' => $text, 'x' => $pad, 'y' => $y, 'w' => $w - 2 * $pad, 'h' => $h,
            'font' => $font, 'size' => $size, 'color' => $color, 'align' => 'center', 'line' => 1.25] + $extra;
    }

    private function qr(float $x, float $y, float $s, string $dark = '#111111', string $light = '#ffffff'): array
    {
        return ['id' => 'qr'.(++$this->n), 'type' => 'qr', 'name' => 'Entrance QR', 'x' => $x, 'y' => $y, 'w' => $s, 'h' => $s, 'color' => $dark, 'bg' => $light];
    }

    private function shape(string $shape, float $x, float $y, float $w, float $h, array $style): array
    {
        return ['id' => 's'.(++$this->n), 'type' => 'shape', 'shape' => $shape, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h] + $style;
    }

    private function line(float $cardW, float $y, float $len, string $color, float $t = 0.3): array
    {
        return $this->shape('line', ($cardW - $len) / 2, $y, $len, $t, ['stroke' => $color, 'stroke_width' => $t]);
    }

    private function templates(): array
    {
        $w = 148;
        $note = fn (float $y, string $c, float $cw = 148) => $this->text($cw, 'Please present this code at the entrance', $y, 4, 'Montserrat', 5.5, $c, ['upper' => true, 'spacing' => 0.15]);

        return [
            [
                'name' => 'Golden Elegance', 'category' => 'luxury', 'width_mm' => 148, 'height_mm' => 210,
                'design' => [
                    'message' => 'Dinner and dancing to follow',
                    'background' => ['color' => '#14110e', 'border_color' => '#b08d57', 'border_width' => 0.4, 'border_inset' => 6],
                    'elements' => [
                        $this->text($w, 'Together with their families', 20, 5, 'Cinzel', 7, '#c9ab7c', ['upper' => true, 'spacing' => 0.3]),
                        $this->text($w, '{{bride_name}}', 30, 18, 'Great Vibes', 40, '#e8d5b0'),
                        $this->text($w, '&', 49, 9, 'Playfair Display', 18, '#b08d57', ['italic' => true]),
                        $this->text($w, '{{groom_name}}', 58, 18, 'Great Vibes', 40, '#e8d5b0'),
                        $this->text($w, 'request the pleasure of the company of', 84, 6, 'Cormorant Garamond', 11, '#f4ede3', ['italic' => true]),
                        $this->text($w, '{{guest_name}}', 92, 9, 'Playfair Display', 16, '#e8d5b0', ['italic' => true]),
                        $this->line($w, 106, 30, '#b08d57'),
                        $this->text($w, '{{wedding_date}}', 111, 5, 'Cinzel', 9, '#f4ede3', ['upper' => true, 'spacing' => 0.12]),
                        $this->text($w, '{{wedding_time}} · {{venue}}', 118, 11, 'Cormorant Garamond', 12, '#f4ede3'),
                        $this->text($w, '{{invitation_message}}', 131, 12, 'Cormorant Garamond', 10.5, '#c9ab7c', ['italic' => true]),
                        $this->qr(57, 152, 34, '#14110e'),
                        $note(189, '#c9ab7c'),
                    ],
                ],
            ],
            [
                'name' => 'Pure Minimal', 'category' => 'minimal', 'width_mm' => 148, 'height_mm' => 210,
                'design' => [
                    'message' => 'Reception to follow',
                    'background' => ['color' => '#ffffff'],
                    'elements' => [
                        $this->text($w, 'The wedding of', 30, 5, 'Montserrat', 7, '#777777', ['upper' => true, 'spacing' => 0.35]),
                        $this->text($w, "{{bride_name}}\n&\n{{groom_name}}", 42, 48, 'Playfair Display', 26, '#111111', ['line' => 1.15]),
                        $this->line($w, 98, 16, '#111111', 0.25),
                        $this->text($w, 'Dear {{guest_name}}, you are invited', 106, 6, 'Montserrat', 9, '#333333'),
                        $this->text($w, '{{wedding_date}}', 118, 6, 'Montserrat', 9, '#111111', ['bold' => true, 'upper' => true, 'spacing' => 0.12]),
                        $this->text($w, '{{wedding_time}} · {{venue}}', 125, 10, 'Montserrat', 8.5, '#555555'),
                        $this->text($w, '{{invitation_message}}', 136, 8, 'Montserrat', 8, '#777777'),
                        $this->qr(59, 156, 30),
                        $note(189, '#999999'),
                    ],
                ],
            ],
            [
                'name' => 'Blush Garden', 'category' => 'floral', 'width_mm' => 148, 'height_mm' => 210,
                'design' => [
                    'message' => 'Join us for a day of love and laughter',
                    'background' => ['color' => '#fbf3ef', 'border_color' => '#d8a7a0', 'border_width' => 0.3, 'border_inset' => 5],
                    'elements' => [
                        $this->shape('ellipse', -22, -22, 60, 60, ['fill' => '#f1d3cf', 'opacity' => 0.8]),
                        $this->shape('ellipse', 18, -14, 26, 26, ['fill' => '#e8b9b2', 'opacity' => 0.6]),
                        $this->shape('ellipse', 112, 176, 60, 60, ['fill' => '#f1d3cf', 'opacity' => 0.8]),
                        $this->shape('ellipse', 104, 196, 22, 22, ['fill' => '#cfe3d4', 'opacity' => 0.9]),
                        $this->text($w, 'Save the date', 34, 6, 'Montserrat', 7, '#a26769', ['upper' => true, 'spacing' => 0.3]),
                        $this->text($w, '{{bride_name}} & {{groom_name}}', 44, 30, 'Parisienne', 34, '#7a4b55'),
                        $this->text($w, '{{invitation_message}}', 78, 10, 'Lora', 10, '#7a4b55', ['italic' => true]),
                        $this->text($w, 'Dear {{guest_name}}', 94, 7, 'Lora', 12, '#5c3a42'),
                        $this->text($w, '{{wedding_date}}', 106, 6, 'Lora', 10.5, '#5c3a42', ['bold' => true]),
                        $this->text($w, '{{wedding_time}} · {{venue}}', 113, 10, 'Lora', 9.5, '#7a4b55'),
                        $this->qr(58, 140, 32, '#5c3a42'),
                        $note(175, '#a26769'),
                    ],
                ],
            ],
            [
                'name' => 'Kitenge Heritage', 'category' => 'african', 'width_mm' => 148, 'height_mm' => 210,
                'design' => [
                    'message' => 'Karibu tusherehekee pamoja',
                    'background' => ['color' => '#fff8ec'],
                    'elements' => [
                        $this->shape('rect', 0, 0, 148, 10, ['fill' => '#c2410c']),
                        $this->shape('rect', 0, 10, 148, 3, ['fill' => '#f59e0b']),
                        $this->shape('rect', 0, 13, 148, 2, ['fill' => '#065f46']),
                        $this->shape('rect', 0, 195, 148, 2, ['fill' => '#065f46']),
                        $this->shape('rect', 0, 197, 148, 3, ['fill' => '#f59e0b']),
                        $this->shape('rect', 0, 200, 148, 10, ['fill' => '#c2410c']),
                        $this->text($w, 'Karibu · You are invited', 26, 6, 'Montserrat', 8, '#065f46', ['bold' => true, 'upper' => true, 'spacing' => 0.25]),
                        $this->text($w, '{{bride_name}}', 38, 14, 'Cinzel', 26, '#7c2d12', ['bold' => true]),
                        $this->text($w, '&', 52, 8, 'Cinzel', 14, '#c2410c'),
                        $this->text($w, '{{groom_name}}', 60, 14, 'Cinzel', 26, '#7c2d12', ['bold' => true]),
                        $this->text($w, '{{invitation_message}}', 80, 8, 'Lora', 11, '#065f46', ['italic' => true]),
                        $this->text($w, 'Mpendwa {{guest_name}}', 93, 7, 'Montserrat', 11, '#1f2937', ['bold' => true]),
                        $this->text($w, '{{wedding_date}}', 104, 6, 'Montserrat', 9.5, '#7c2d12', ['upper' => true, 'spacing' => 0.1]),
                        $this->text($w, '{{wedding_time}} · {{venue}}', 111, 10, 'Montserrat', 9, '#1f2937'),
                        $this->qr(57, 140, 34, '#1f2937'),
                        $note(177, '#065f46'),
                    ],
                ],
            ],
            [
                'name' => 'Nikah Emerald', 'category' => 'islamic', 'width_mm' => 148, 'height_mm' => 210,
                'design' => [
                    'message' => 'And among His signs is that He created for you mates that you may find tranquillity in them. (Ar-Rum 30:21)',
                    'background' => ['color' => '#0f3d33', 'border_color' => '#d4af6a', 'border_width' => 0.5, 'border_inset' => 6],
                    'elements' => [
                        $this->text($w, 'بِسْمِ ٱللَّٰهِ ٱلرَّحْمَٰنِ ٱلرَّحِيمِ', 16, 10, 'Amiri', 16, '#d4af6a'),
                        $this->text($w, 'The Nikah of', 32, 6, 'Cinzel', 8, '#e9dcc0', ['upper' => true, 'spacing' => 0.3]),
                        $this->text($w, '{{bride_name}} & {{groom_name}}', 40, 22, 'Amiri', 26, '#f6efe0', ['bold' => true]),
                        $this->line($w, 66, 30, '#d4af6a'),
                        $this->text($w, '{{invitation_message}}', 71, 16, 'Amiri', 9.5, '#e9dcc0', ['italic' => true]),
                        $this->text($w, 'Dear {{guest_name}}, we request your presence', 92, 7, 'Lora', 10.5, '#f6efe0'),
                        $this->text($w, '{{wedding_date}}', 103, 6, 'Cinzel', 9, '#d4af6a', ['upper' => true, 'spacing' => 0.1]),
                        $this->text($w, '{{wedding_time}} · {{venue}}', 110, 10, 'Lora', 9.5, '#f6efe0'),
                        $this->qr(57, 138, 34, '#0f3d33'),
                        $note(175, '#d4af6a'),
                    ],
                ],
            ],
            [
                'name' => 'Holy Matrimony', 'category' => 'christian', 'width_mm' => 148, 'height_mm' => 210,
                'design' => [
                    'message' => 'Love is patient, love is kind. (1 Corinthians 13:4)',
                    'background' => ['color' => '#ffffff', 'border_color' => '#1e3a5f', 'border_width' => 0.6, 'border_inset' => 7],
                    'elements' => [
                        $this->text($w, '✝', 18, 12, 'Playfair Display', 24, '#b08d57'),
                        $this->text($w, 'Holy Matrimony', 32, 6, 'Cinzel', 8, '#1e3a5f', ['upper' => true, 'spacing' => 0.3]),
                        $this->text($w, '{{bride_name}}', 42, 14, 'Dancing Script', 30, '#1e3a5f'),
                        $this->text($w, 'and', 56, 6, 'Lora', 10, '#b08d57', ['italic' => true]),
                        $this->text($w, '{{groom_name}}', 62, 14, 'Dancing Script', 30, '#1e3a5f'),
                        $this->text($w, '{{invitation_message}}', 81, 10, 'Lora', 9.5, '#475569', ['italic' => true]),
                        $this->text($w, 'Dear {{guest_name}}, you are warmly invited', 96, 7, 'Lora', 10.5, '#1e293b'),
                        $this->text($w, '{{wedding_date}}', 107, 6, 'Cinzel', 9, '#1e3a5f', ['upper' => true, 'spacing' => 0.1]),
                        $this->text($w, '{{wedding_time}} · {{venue}}', 114, 10, 'Lora', 9.5, '#1e293b'),
                        $this->qr(57, 140, 34, '#1e3a5f'),
                        $note(177, '#1e3a5f'),
                    ],
                ],
            ],
            [
                'name' => 'Modern Split', 'category' => 'modern', 'width_mm' => 210, 'height_mm' => 148,
                'design' => [
                    'message' => 'Celebrate with us',
                    'background' => ['color' => '#f7f5f2'],
                    'elements' => [
                        $this->shape('rect', 0, 0, 120, 148, ['fill' => '#1f2937']),
                        $this->text(120, 'We are getting married', 26, 6, 'Montserrat', 7.5, '#d1b07a', ['upper' => true, 'spacing' => 0.3]),
                        $this->text(120, "{{bride_name}}\n&\n{{groom_name}}", 38, 52, 'Playfair Display', 26, '#ffffff', ['line' => 1.15]),
                        $this->text(120, '{{invitation_message}}', 96, 8, 'Montserrat', 9, '#d1d5db'),
                        $this->text(120, '{{wedding_date}} · {{wedding_time}}', 110, 6, 'Montserrat', 8.5, '#ffffff', ['bold' => true]),
                        $this->text(120, '{{venue}}', 117, 10, 'Montserrat', 8.5, '#d1d5db'),
                        ['id' => 'gn', 'type' => 'text', 'text' => "Admit\n{{guest_name}}", 'x' => 126, 'y' => 26, 'w' => 78, 'h' => 20, 'font' => 'Playfair Display', 'size' => 13, 'color' => '#1f2937', 'align' => 'center', 'line' => 1.3],
                        $this->qr(145, 52, 40, '#1f2937'),
                        ['id' => 'gq', 'type' => 'text', 'text' => 'Scan at the entrance', 'x' => 126, 'y' => 96, 'w' => 78, 'h' => 5, 'font' => 'Montserrat', 'size' => 6, 'color' => '#6b7280', 'align' => 'center', 'upper' => true, 'spacing' => 0.15],
                        ['id' => 'gt', 'type' => 'text', 'text' => 'Table {{table}} · {{party_count}} guest(s)', 'x' => 126, 'y' => 106, 'w' => 78, 'h' => 6, 'font' => 'Montserrat', 'size' => 8, 'color' => '#1f2937', 'align' => 'center'],
                    ],
                ],
            ],
            [
                'name' => 'Square Celebration', 'category' => 'modern', 'width_mm' => 150, 'height_mm' => 150,
                'design' => [
                    'message' => '',
                    'background' => ['color' => '#fdf6e9', 'border_color' => '#b08d57', 'border_width' => 1.2, 'border_inset' => 0],
                    'elements' => [
                        $this->text(150, 'You are invited', 14, 6, 'Montserrat', 7, '#b08d57', ['upper' => true, 'spacing' => 0.3]),
                        $this->text(150, '{{bride_name}} & {{groom_name}}', 22, 16, 'Great Vibes', 30, '#3f3324'),
                        $this->text(150, '{{guest_name}}', 42, 7, 'Playfair Display', 12, '#3f3324', ['italic' => true]),
                        $this->text(150, '{{wedding_date}} · {{wedding_time}}', 52, 6, 'Montserrat', 8, '#3f3324', ['bold' => true]),
                        $this->text(150, '{{venue}}', 59, 6, 'Montserrat', 8, '#6b5a43'),
                        $this->qr(58, 76, 34, '#3f3324'),
                        $note(114, '#b08d57', 150),
                    ],
                ],
            ],
        ];
    }

    /** Free-positioned text (left aligned unless given). */
    private function at(float $x, float $y, float $w, float $h, string $text, string $font, float $size, string $color, array $extra = []): array
    {
        return ['id' => 't'.(++$this->n), 'type' => 'text', 'text' => $text, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h,
            'font' => $font, 'size' => $size, 'color' => $color, 'align' => 'left', 'line' => 1.25] + $extra;
    }

    private function make(string $name, string $category, float $w, float $h, string $message, array $background, array $elements): array
    {
        return ['name' => $name, 'category' => $category, 'width_mm' => $w, 'height_mm' => $h,
            'design' => ['message' => $message, 'background' => $background, 'elements' => $elements]];
    }

    private function noteText(float $y, string $color, float $cw = 148): array
    {
        return $this->text($cw, 'Please present this code at the entrance', $y, 4, 'Montserrat', 5.5, $color, ['upper' => true, 'spacing' => 0.15]);
    }

    /**
     * Centred A5 portrait. $p: bg, fg, accent, muted, qr. $f: script, serif, sans.
     * $eyebrow: null (decoration takes its place), a string, or [text, font, size].
     */
    private function classic(string $name, string $cat, array $p, array $f, string $message, string|array|null $eyebrow = 'Together with their families', array $decor = [], bool $border = true): array
    {
        $w = 148;
        $els = $decor;
        if ($eyebrow !== null) {
            [$text, $font, $size] = is_array($eyebrow) ? $eyebrow : [$eyebrow, $f['sans'], 7];
            $els[] = $this->text($w, $text, 18, 8, $font, $size, $p['accent'], is_array($eyebrow) ? [] : ['upper' => true, 'spacing' => 0.3]);
        }

        return $this->make($name, $cat, 148, 210, $message,
            ['color' => $p['bg'], 'border_color' => $border ? $p['accent'] : 'transparent', 'border_width' => $border ? 0.4 : 0, 'border_inset' => 6],
            array_merge($els, [
                $this->text($w, '{{bride_name}}', 30, 18, $f['script'], 36, $p['fg']),
                $this->text($w, '&', 49, 9, $f['serif'], 16, $p['accent'], ['italic' => true]),
                $this->text($w, '{{groom_name}}', 58, 18, $f['script'], 36, $p['fg']),
                $this->text($w, 'request the pleasure of the company of', 84, 6, $f['serif'], 11, $p['muted'], ['italic' => true]),
                $this->text($w, '{{guest_name}}', 92, 9, $f['serif'], 16, $p['fg'], ['italic' => true]),
                $this->line($w, 106, 30, $p['accent']),
                $this->text($w, '{{wedding_date}}', 111, 5, $f['sans'], 8.5, $p['fg'], ['upper' => true, 'spacing' => 0.12]),
                $this->text($w, '{{wedding_time}} · {{venue}}', 118, 11, $f['serif'], 11, $p['muted']),
                $this->text($w, '{{invitation_message}}', 131, 14, $f['serif'], 10, $p['accent'], ['italic' => true]),
                $this->qr(57, 152, 34, $p['qr']),
                $this->noteText(189, $p['accent']),
            ]));
    }

    /** Arch window behind the names. $p adds panel (arch colour) and ink (text inside the arch). */
    private function arch(string $name, string $cat, array $p, array $f, string $message, string $eyebrow, array $decor = []): array
    {
        $w = 148;
        $in = ['pad' => 26];

        return $this->make($name, $cat, 148, 210, $message, ['color' => $p['bg']], array_merge([
            $this->shape('ellipse', 22, 14, 104, 104, ['fill' => $p['panel']]),
            $this->shape('rect', 22, 66, 104, 78, ['fill' => $p['panel']]),
        ], $decor, [
            $this->text($w, $eyebrow, 30, 6, $f['sans'], 7, $p['accent'], $in + ['upper' => true, 'spacing' => 0.3]),
            $this->text($w, '{{bride_name}}', 40, 14, $f['script'], 30, $p['ink'], $in),
            $this->text($w, '&', 55, 7, $f['serif'], 13, $p['accent'], $in + ['italic' => true]),
            $this->text($w, '{{groom_name}}', 62, 14, $f['script'], 30, $p['ink'], $in),
            $this->line($w, 82, 24, $p['accent']),
            $this->text($w, 'Dear {{guest_name}}', 88, 8, $f['serif'], 13, $p['ink'], $in + ['italic' => true]),
            $this->text($w, '{{wedding_date}}', 100, 5, $f['sans'], 8, $p['ink'], $in + ['upper' => true, 'spacing' => 0.1]),
            $this->text($w, '{{wedding_time}} · {{venue}}', 107, 12, $f['serif'], 9.5, $p['ink'], $in),
            $this->text($w, '{{invitation_message}}', 146, 10, $f['serif'], 10, $p['fg'], ['italic' => true]),
            $this->qr(60, 158, 28, $p['qr']),
            $this->noteText(189, $p['fg']),
        ]));
    }

    /** Art deco: double frame, diamonds and fan lines. */
    private function deco(string $name, string $cat, array $p, string $message): array
    {
        $w = 148;
        $diamond = fn ($x, $y, $s) => $this->shape('rect', $x, $y, $s, $s, ['fill' => $p['accent'], 'rotation' => 45]);
        $fan = [];
        foreach ([-50, -30, 30, 50] as $deg) {
            $fan[] = $this->shape('line', 54, 17, 40, 0.3, ['stroke' => $p['accent'], 'stroke_width' => 0.3, 'rotation' => $deg, 'opacity' => 0.7]);
        }

        return $this->make($name, $cat, 148, 210, $message, ['color' => $p['bg'], 'border_color' => $p['accent'], 'border_width' => 0.7, 'border_inset' => 5],
            array_merge([$this->shape('rect', 8.5, 8.5, 131, 193, ['fill' => 'transparent', 'stroke' => $p['accent'], 'stroke_width' => 0.25])], $fan, [
                $diamond(71, 14, 6), $diamond(14, 14, 4), $diamond(130, 14, 4), $diamond(14, 192, 4), $diamond(130, 192, 4),
                $this->text($w, 'You are cordially invited', 26, 5, 'Cinzel', 7, $p['accent'], ['upper' => true, 'spacing' => 0.35]),
                $this->text($w, '{{bride_name}}', 36, 12, 'Cinzel', 22, $p['fg'], ['spacing' => 0.08]),
                $this->text($w, '&', 49, 8, 'Playfair Display', 14, $p['accent'], ['italic' => true]),
                $this->text($w, '{{groom_name}}', 58, 12, 'Cinzel', 22, $p['fg'], ['spacing' => 0.08]),
                $this->line($w, 75, 50, $p['accent']),
                $this->text($w, '{{guest_name}}', 80, 8, 'Cormorant Garamond', 15, $p['fg'], ['italic' => true]),
                $this->text($w, '{{wedding_date}}', 93, 5, 'Cinzel', 8.5, $p['accent'], ['spacing' => 0.12]),
                $this->text($w, '{{wedding_time}} · {{venue}}', 100, 11, 'Cormorant Garamond', 11, $p['fg']),
                $this->text($w, '{{invitation_message}}', 113, 11, 'Cormorant Garamond', 10, $p['accent'], ['italic' => true]),
                $diamond(72, 128, 4),
                $this->qr(57, 138, 34, $p['bg'], '#ffffff'),
                $this->noteText(176, $p['accent']),
            ]));
    }

    /** Leaves (rotated ellipses) and berries clustered in two corners. */
    private function leaves(array $colors): array
    {
        $spots = [[4, 6, 30], [14, 2, -20], [-2, 22, 60], [22, 12, 10], [8, 30, 80], [116, 168, 30], [126, 160, -25], [108, 182, 70], [130, 178, 15], [120, 190, -60]];
        $els = [];
        foreach ($spots as $i => [$x, $y, $deg]) {
            $els[] = $this->shape('ellipse', $x, $y, 7, 20, ['fill' => $colors[$i % count($colors)], 'rotation' => $deg, 'opacity' => 0.85]);
        }
        foreach ([[30, 8], [33, 13], [112, 192], [106, 186]] as $i => [$x, $y]) {
            $els[] = $this->shape('ellipse', $x, $y, 3, 3, ['fill' => $colors[($i + 1) % count($colors)]]);
        }

        return $els;
    }

    /** Coloured top band holding the names; details below. $p adds band and onband. */
    private function band(string $name, string $cat, array $p, array $f, string $message, string $eyebrow, array $decor = [], array $nameStyle = []): array
    {
        $w = 148;

        return $this->make($name, $cat, 148, 210, $message, ['color' => $p['bg']], array_merge([
            $this->shape('rect', 0, 0, 148, 72, ['fill' => $p['band']]),
        ], $decor, [
            $this->text($w, $eyebrow, 14, 6, $f['sans'], 7.5, $p['onband'], ['upper' => true, 'spacing' => 0.3, 'bold' => true]),
            $this->text($w, '{{bride_name}} & {{groom_name}}', 24, 28, $nameStyle['font'] ?? $f['script'], $nameStyle['size'] ?? 32, $p['onband'], ['line' => 1.1] + array_diff_key($nameStyle, ['font' => 1, 'size' => 1])),
            $this->text($w, '{{wedding_date}}', 56, 6, $f['sans'], 8.5, $p['onband'], ['upper' => true, 'spacing' => 0.15]),
            $this->text($w, 'Dear {{guest_name}},', 82, 8, $f['serif'], 13, $p['fg'], ['italic' => true]),
            $this->text($w, '{{invitation_message}}', 92, 14, $f['serif'], 10.5, $p['muted']),
            $this->text($w, '{{wedding_time}} · {{venue}}', 110, 12, $f['sans'], 9, $p['fg'], ['bold' => true]),
            $this->qr(57, 134, 34, $p['qr']),
            $this->noteText(172, $p['accent']),
        ]));
    }

    private function moreTemplates(): array
    {
        $lux = ['script' => 'Great Vibes', 'serif' => 'Cormorant Garamond', 'sans' => 'Cinzel'];
        $soft = ['script' => 'Parisienne', 'serif' => 'Lora', 'sans' => 'Montserrat'];
        $clean = ['script' => 'Dancing Script', 'serif' => 'Lora', 'sans' => 'Montserrat'];
        $arabic = ['script' => 'Amiri', 'serif' => 'Amiri', 'sans' => 'Cinzel'];

        $t = [];
        $t[] = $this->classic('Ivory Classic', 'luxury', ['bg' => '#fbf7ef', 'fg' => '#3b2f22', 'accent' => '#b08d57', 'muted' => '#6b5d4b', 'qr' => '#3b2f22'], ['sans' => 'Montserrat'] + $lux, 'Reception and dinner to follow');
        $t[] = $this->classic('Midnight Navy', 'luxury', ['bg' => '#0f1b33', 'fg' => '#f3ead7', 'accent' => '#d4af6a', 'muted' => '#c8c2b4', 'qr' => '#0f1b33'], ['script' => 'Parisienne', 'serif' => 'Playfair Display', 'sans' => 'Cinzel'], 'Black tie · Dinner and dancing');
        $t[] = $this->classic('Royal Purple', 'luxury', ['bg' => '#2e1a47', 'fg' => '#f5ecff', 'accent' => '#d8b768', 'muted' => '#cbbbe0', 'qr' => '#2e1a47'], $lux, 'A royal celebration of love');
        $t[] = $this->arch('Rose Gold Arch', 'floral', ['bg' => '#fdf1ee', 'panel' => '#f6d9d3', 'ink' => '#6d3b47', 'fg' => '#6d3b47', 'accent' => '#b76e79', 'qr' => '#6d3b47'], $soft, 'With joy in our hearts', 'Save the date');
        $t[] = $this->arch('Sage Arch', 'minimal', ['bg' => '#f6f7f2', 'panel' => '#dfe6d6', 'ink' => '#2f3d2c', 'fg' => '#2f3d2c', 'accent' => '#6b8f5e', 'qr' => '#2f3d2c'], $clean, 'Simple, joyful, together', 'We are getting married');
        $studs = [];
        foreach ([[30, 70], [116, 70], [30, 100], [116, 100], [30, 130], [116, 130]] as [$x, $y]) {
            $studs[] = $this->shape('ellipse', $x - 1, $y, 2.5, 2.5, ['fill' => '#e0b05c']);
        }
        $t[] = $this->arch('Swahili Coast', 'african', ['bg' => '#f4ead8', 'panel' => '#1f6f78', 'ink' => '#ffffff', 'fg' => '#1f4e55', 'accent' => '#e0b05c', 'qr' => '#1f4e55'], ['script' => 'Parisienne', 'serif' => 'Lora', 'sans' => 'Montserrat'], 'Karibu tusherehekee pamoja pwani', 'Karibu · You are invited', $studs);
        $t[] = $this->deco('Art Deco Noir', 'luxury', ['bg' => '#0b0b0b', 'fg' => '#f1e6c8', 'accent' => '#c9a54c'], 'An evening of glamour');
        $t[] = $this->deco('Gatsby Emerald', 'luxury', ['bg' => '#0c3b2e', 'fg' => '#f3ecd6', 'accent' => '#d4b464'], 'Cocktails, dinner and dancing');
        $t[] = $this->classic('Eucalyptus', 'floral', ['bg' => '#fbfcf8', 'fg' => '#2f4237', 'accent' => '#7a9a83', 'muted' => '#5a6b5f', 'qr' => '#2f4237'], $soft, 'Love grows here', 'Together with their families', $this->leaves(['#9db8a4', '#7a9a83', '#c3d5c6']), false);
        $t[] = $this->classic('Tropical Bloom', 'floral', ['bg' => '#fff7f0', 'fg' => '#4a2c2a', 'accent' => '#e0705a', 'muted' => '#7a5a55', 'qr' => '#4a2c2a'], $clean, 'Sunshine, flowers and forever', 'Join us', $this->leaves(['#2a9d8f', '#e9c46a', '#f4a261', '#e76f51']), false);

        $checks = [];
        foreach ([18, 46, 74, 102, 130] as $x) {
            $checks[] = $this->shape('rect', $x, 0, 3, 72, ['fill' => '#1e3a8a', 'opacity' => 0.55]);
        }
        foreach ([8, 30, 52] as $y) {
            $checks[] = $this->shape('rect', 0, $y, 148, 2, ['fill' => '#111827', 'opacity' => 0.45]);
        }
        $t[] = $this->band('Maasai Shuka', 'african', ['bg' => '#fffaf3', 'band' => '#b91c1c', 'onband' => '#ffffff', 'fg' => '#1f2937', 'accent' => '#b91c1c', 'muted' => '#4b5563', 'qr' => '#1f2937'], $clean, 'Karibu sana kwenye sherehe yetu', 'Karibu · Harusi', $checks, ['font' => 'Cinzel', 'size' => 24, 'bold' => true]);
        $kanga = [$this->shape('rect', 0, 64, 148, 4, ['fill' => '#f97316']), $this->shape('rect', 0, 68, 148, 4, ['fill' => '#facc15']),
            $this->shape('rect', 0, 0, 148, 4, ['fill' => '#facc15']), $this->shape('rect', 0, 206, 148, 4, ['fill' => '#6b21a8'])];
        $t[] = $this->band('Kanga Sunset', 'african', ['bg' => '#fff7ed', 'band' => '#6b21a8', 'onband' => '#fff7ed', 'fg' => '#3b0764', 'accent' => '#c2410c', 'muted' => '#6b4f7a', 'qr' => '#3b0764'], $soft, 'Penye nia pana njia', 'Mwaliko wa harusi', $kanga);
        $t[] = $this->band('Terracotta Modern', 'modern', ['bg' => '#f8efe6', 'band' => '#c2603d', 'onband' => '#fff8f1', 'fg' => '#3d2418', 'accent' => '#c2603d', 'muted' => '#7a5a4a', 'qr' => '#3d2418'], $clean, 'Good food, good people, great love', 'The wedding of', [], ['font' => 'Montserrat', 'size' => 20, 'bold' => true, 'upper' => true, 'spacing' => 0.06]);

        $crescent = [$this->shape('ellipse', 62, 8, 22, 22, ['fill' => '#d4af6a']), $this->shape('ellipse', 67, 5, 22, 22, ['fill' => '#13254a']),
            $this->shape('rect', 82, 12, 3, 3, ['fill' => '#d4af6a', 'rotation' => 45])];
        $t[] = $this->classic('Crescent Gold', 'islamic', ['bg' => '#13254a', 'fg' => '#f4ecd8', 'accent' => '#d4af6a', 'muted' => '#c9c3b3', 'qr' => '#13254a'], $arabic, 'And We created you in pairs. (An-Naba 78:8)', null, $crescent);
        $t[] = $this->classic('Walima Ivory', 'islamic', ['bg' => '#fbf8f1', 'fg' => '#1f4d3a', 'accent' => '#b08d57', 'muted' => '#4f6b5e', 'qr' => '#1f4d3a'], $arabic, 'Walima reception after the Nikah', ['بارك الله لكما وبارك عليكما', 'Amiri', 14]);
        $cross = [$this->shape('rect', 72.5, 9, 3, 19, ['fill' => '#a8324a']), $this->shape('rect', 66, 14, 16, 3, ['fill' => '#a8324a'])];
        $t[] = $this->classic('Grace Chapel', 'christian', ['bg' => '#ffffff', 'fg' => '#5b1a2a', 'accent' => '#a8324a', 'muted' => '#6b4b52', 'qr' => '#5b1a2a'], ['sans' => 'Cinzel'] + $clean, 'What God has joined together, let no one separate. (Mark 10:9)', null, $cross);
        $rings = [$this->shape('ellipse', 57, 8, 20, 20, ['fill' => 'transparent', 'stroke' => '#b08d57', 'stroke_width' => 0.8]),
            $this->shape('ellipse', 71, 8, 20, 20, ['fill' => 'transparent', 'stroke' => '#b08d57', 'stroke_width' => 0.8])];
        $t[] = $this->classic('Covenant Rings', 'christian', ['bg' => '#f9f6f0', 'fg' => '#2b2b2b', 'accent' => '#b08d57', 'muted' => '#5b5650', 'qr' => '#2b2b2b'], ['sans' => 'Montserrat'] + $lux, 'A cord of three strands is not quickly broken. (Ecclesiastes 4:12)', null, $rings);

        // Monogram
        $m = ['bg' => '#fff5f3', 'fg' => '#4b3b3b', 'accent' => '#c98b8b'];
        $t[] = $this->make('Monogram Blush', 'minimal', 148, 210, 'Celebrate love with us', ['color' => $m['bg']], [
            $this->shape('ellipse', 39, 18, 70, 70, ['fill' => 'transparent', 'stroke' => $m['accent'], 'stroke_width' => 0.6]),
            $this->shape('ellipse', 42, 21, 64, 64, ['fill' => 'transparent', 'stroke' => $m['accent'], 'stroke_width' => 0.2]),
            $this->text(148, '&', 32, 40, 'Great Vibes', 72, $m['accent']),
            $this->text(148, '{{bride_name}} & {{groom_name}}', 96, 12, 'Playfair Display', 20, $m['fg']),
            $this->text(148, 'Dear {{guest_name}}, you are invited', 114, 7, 'Lora', 11, $m['fg'], ['italic' => true]),
            $this->text(148, '{{wedding_date}}', 124, 5, 'Montserrat', 8, $m['fg'], ['upper' => true, 'spacing' => 0.15]),
            $this->text(148, '{{wedding_time}} · {{venue}}', 131, 10, 'Lora', 9.5, $m['fg']),
            $this->text(148, '{{invitation_message}}', 143, 8, 'Lora', 9.5, $m['accent'], ['italic' => true]),
            $this->qr(59, 156, 30, $m['fg']),
            $this->noteText(190, $m['accent']),
        ]);

        // Ticket (DL)
        $k = ['bg' => '#111111', 'fg' => '#ffffff', 'accent' => '#facc15', 'muted' => '#a3a3a3'];
        $t[] = $this->make('Concert Ticket', 'modern', 99, 210, 'Live music · Dinner · Dancing', ['color' => $k['bg']], [
            $this->text(99, 'Wedding celebration', 14, 5, 'Montserrat', 7, $k['accent'], ['upper' => true, 'spacing' => 0.3, 'bold' => true, 'pad' => 8]),
            $this->text(99, "{{bride_name}}\n&\n{{groom_name}}", 24, 42, 'Playfair Display', 24, $k['fg'], ['line' => 1.1, 'pad' => 8]),
            $this->line(99, 70, 30, $k['accent']),
            $this->text(99, '{{wedding_date}}', 76, 6, 'Montserrat', 9, $k['fg'], ['bold' => true, 'upper' => true, 'pad' => 8]),
            $this->text(99, '{{wedding_time}}', 83, 5, 'Montserrat', 9, $k['accent'], ['pad' => 8]),
            $this->text(99, '{{venue}}', 90, 12, 'Montserrat', 9, $k['muted'], ['pad' => 8]),
            $this->text(99, '{{invitation_message}}', 104, 14, 'Lora', 9.5, $k['accent'], ['italic' => true, 'pad' => 8]),
            $this->shape('ellipse', -5, 137, 10, 10, ['fill' => '#ffffff']),
            $this->shape('ellipse', 94, 137, 10, 10, ['fill' => '#ffffff']),
            $this->shape('line', 8, 142, 83, 0.3, ['stroke' => $k['muted'], 'stroke_width' => 0.3]),
            $this->text(99, 'Admit {{party_count}}', 148, 5, 'Montserrat', 8, $k['accent'], ['upper' => true, 'spacing' => 0.3, 'bold' => true, 'pad' => 8]),
            $this->text(99, '{{guest_name}}', 155, 8, 'Playfair Display', 13, $k['fg'], ['pad' => 8]),
            $this->qr(32.5, 166, 34, $k['bg']),
        ]);

        // Boarding pass (landscape DL)
        $b = ['band' => '#0e7490', 'fg' => '#0f172a', 'muted' => '#64748b'];
        $label = fn ($x, $y, $l, $v, $w = 60) => [
            $this->at($x, $y, $w, 4, $l, 'Montserrat', 6, $b['muted'], ['upper' => true, 'spacing' => 0.2]),
            $this->at($x, $y + 4, $w, 7, $v, 'Montserrat', 10, $b['fg'], ['bold' => true]),
        ];
        $t[] = $this->make('Boarding Pass', 'modern', 210, 99, 'Destination: happily ever after', ['color' => '#ffffff'], array_merge([
            $this->shape('rect', 0, 0, 210, 16, ['fill' => $b['band']]),
            $this->at(8, 4, 120, 8, 'BOARDING PASS · Flight to Forever', 'Montserrat', 10, '#ffffff', ['bold' => true, 'spacing' => 0.1]),
            $this->at(150, 4, 52, 8, '{{couple}}', 'Montserrat', 8, '#ffffff', ['align' => 'right']),
            $this->at(8, 22, 135, 14, '{{bride_name}} & {{groom_name}}', 'Playfair Display', 20, $b['fg']),
        ], $label(8, 40, 'Passenger', '{{guest_name}}', 130), $label(8, 56, 'Date', '{{wedding_date}}', 80), $label(92, 56, 'Boarding', '{{wedding_time}}', 50),
            $label(8, 72, 'Gate', '{{venue}}', 84), $label(98, 72, 'Seat', 'Table {{table}}', 44), [
                $this->shape('line', 150, 18, 0.3, 78, ['stroke' => '#cbd5e1', 'stroke_width' => 0.3]),
                $this->qr(160, 26, 40, $b['fg']),
                $this->at(152, 70, 56, 5, 'Scan at the gate', 'Montserrat', 6, $b['muted'], ['align' => 'center', 'upper' => true, 'spacing' => 0.2]),
                $this->at(152, 77, 56, 12, '{{invitation_message}}', 'Lora', 8, $b['band'], ['align' => 'center', 'italic' => true]),
            ]));

        // Square
        $q = ['bg' => '#f5f0fb', 'fg' => '#3f2d56', 'accent' => '#8b6bb8'];
        $t[] = $this->make('Lavender Square', 'floral', 150, 150, 'Bloom with us', ['color' => $q['bg'], 'border_color' => $q['accent'], 'border_width' => 0.3, 'border_inset' => 5], [
            $this->shape('ellipse', -15, -15, 40, 40, ['fill' => '#d9c8ef', 'opacity' => 0.8]),
            $this->shape('ellipse', 125, 125, 40, 40, ['fill' => '#d9c8ef', 'opacity' => 0.8]),
            $this->shape('ellipse', 118, 132, 12, 12, ['fill' => '#b79ad9']),
            $this->text(150, 'You are invited', 14, 6, 'Montserrat', 7, $q['accent'], ['upper' => true, 'spacing' => 0.3]),
            $this->text(150, '{{bride_name}} & {{groom_name}}', 22, 16, 'Parisienne', 30, $q['fg']),
            $this->text(150, '{{guest_name}}', 41, 7, 'Lora', 12, $q['fg'], ['italic' => true]),
            $this->text(150, '{{wedding_date}} · {{wedding_time}}', 51, 6, 'Montserrat', 8, $q['fg'], ['bold' => true]),
            $this->text(150, '{{venue}}', 58, 6, 'Montserrat', 8, $q['accent']),
            $this->qr(58, 74, 34, $q['fg']),
            $this->noteText(112, $q['accent'], 150),
            $this->text(150, '{{invitation_message}}', 120, 6, 'Lora', 9, $q['accent'], ['italic' => true]),
        ]);

        // Postcard (A6 landscape)
        $c = ['fg' => '#222222', 'accent' => '#b08d57', 'muted' => '#666666'];
        $t[] = $this->make('Postcard Simple', 'minimal', 148, 105, 'We would love to see you there', ['color' => '#fffdf8', 'border_color' => '#e5dccb', 'border_width' => 0.3, 'border_inset' => 4], [
            $this->at(10, 12, 86, 5, 'Save the date', 'Montserrat', 7, $c['accent'], ['upper' => true, 'spacing' => 0.3]),
            $this->at(10, 19, 86, 22, '{{bride_name}} & {{groom_name}}', 'Great Vibes', 26, $c['fg'], ['line' => 1.05]),
            $this->at(10, 44, 86, 6, 'Dear {{guest_name}}', 'Lora', 11, $c['fg'], ['italic' => true]),
            $this->at(10, 53, 86, 5, '{{wedding_date}}', 'Montserrat', 8, $c['fg'], ['bold' => true, 'upper' => true]),
            $this->at(10, 60, 86, 10, '{{wedding_time}} · {{venue}}', 'Lora', 9, $c['muted']),
            $this->at(10, 72, 86, 10, '{{invitation_message}}', 'Lora', 9, $c['accent'], ['italic' => true]),
            $this->shape('line', 102, 14, 0.3, 77, ['stroke' => '#e5dccb', 'stroke_width' => 0.3]),
            $this->qr(108, 28, 32, $c['fg']),
            $this->at(104, 63, 40, 8, 'Show this code at the entrance', 'Montserrat', 5.5, $c['muted'], ['align' => 'center', 'upper' => true, 'spacing' => 0.1]),
        ]);

        return $t;
    }

    /** Bundled art from public/invitation-assets (original SVGs). */
    private function img(string $asset, float $x, float $y, float $w, float $h, array $extra = []): array
    {
        return ['id' => 'i'.(++$this->n), 'type' => 'image', 'src' => '/invitation-assets/'.$asset.'.svg', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h]
            + $extra + ['name' => str_replace('-', ' ', $asset), 'fit' => 'contain'];
    }

    private function photo(string $asset, float $x, float $y, float $w, float $h, string $mask = 'rect', array $extra = []): array
    {
        return $this->img($asset, $x, $y, $w, $h, ['name' => 'Couple photo (replace)', 'fit' => 'cover', 'mask' => $mask] + $extra);
    }

    /** The usual centred wording block from $y; returns elements. $p: fg, accent, muted. $f: script, serif, sans. */
    private function wording(float $cw, float $y, array $p, array $f, float $nameSize = 30, float $pad = 12, bool $stackNames = true): array
    {
        $o = ['pad' => $pad];
        $els = [];
        if ($stackNames) {
            $els[] = $this->text($cw, '{{bride_name}}', $y, 14, $f['script'], $nameSize, $p['fg'], $o);
            $els[] = $this->text($cw, '&', $y + 14, 7, $f['serif'], 13, $p['accent'], $o + ['italic' => true]);
            $els[] = $this->text($cw, '{{groom_name}}', $y + 21, 14, $f['script'], $nameSize, $p['fg'], $o);
            $y += 38;
        } else {
            $els[] = $this->text($cw, '{{bride_name}} & {{groom_name}}', $y, 16, $f['script'], $nameSize, $p['fg'], $o);
            $y += 19;
        }

        return array_merge($els, [
            $this->text($cw, 'request the pleasure of the company of', $y, 5, $f['serif'], 9.5, $p['muted'], $o + ['italic' => true]),
            $this->text($cw, '{{guest_name}}', $y + 6, 8, $f['serif'], 14, $p['fg'], $o + ['italic' => true]),
            $this->text($cw, '{{wedding_date}}', $y + 17, 5, $f['sans'], 8, $p['fg'], $o + ['upper' => true, 'spacing' => 0.12]),
            $this->text($cw, '{{wedding_time}} · {{venue}}', $y + 23, 10, $f['serif'], 10, $p['muted'], $o),
            $this->text($cw, '{{invitation_message}}', $y + 34, 9, $f['serif'], 9.5, $p['accent'], $o + ['italic' => true]),
        ]);
    }

    private function artTemplates(): array
    {
        $W = 148;
        $romantic = ['script' => 'Great Vibes', 'serif' => 'Cormorant Garamond', 'sans' => 'Montserrat'];
        $soft = ['script' => 'Parisienne', 'serif' => 'Lora', 'sans' => 'Montserrat'];
        $classic = ['script' => 'Playfair Display', 'serif' => 'Lora', 'sans' => 'Cinzel'];
        $hand = ['script' => 'Dancing Script', 'serif' => 'Lora', 'sans' => 'Montserrat'];
        $arabic = ['script' => 'Amiri', 'serif' => 'Amiri', 'sans' => 'Cinzel'];
        $a5 = fn (string $name, string $cat, string $msg, array $bg, array $els) => $this->make($name, $cat, 148, 210, $msg, $bg, $els);
        $t = [];

        // ---- Floral
        $p = ['fg' => '#6b3a42', 'accent' => '#b8606a', 'muted' => '#8a6a6f'];
        $t[] = $a5('Blush Rose Garden', 'floral', 'Dinner and dancing to follow', ['color' => '#fffaf7'], array_merge([
            $this->img('floral-corner-blush', -6, -6, 80, 80),
            $this->img('floral-corner-blush', 74, 136, 80, 80, ['rotation' => 180]),
            $this->text($W, 'Together with their families', 50, 5, 'Montserrat', 6.5, $p['accent'], ['upper' => true, 'spacing' => 0.3]),
        ], $this->wording($W, 58, $p, $romantic, 32), [$this->qr(16, 168, 26, $p['fg']), $this->at(6, 195, 46, 4, 'Show at the entrance', 'Montserrat', 5, $p['accent'], ['align' => 'center', 'upper' => true])]));

        $p = ['fg' => '#5a1626', 'accent' => '#8e2c3f', 'muted' => '#6e4a50'];
        $t[] = $a5('Burgundy Romance', 'floral', 'Black tie optional', ['color' => '#fbf6f0'], array_merge([
            $this->img('floral-corner-burgundy', 76, -8, 80, 80, ['rotation' => 90]),
            $this->img('floral-corner-burgundy', -8, 138, 80, 80, ['rotation' => -90]),
            $this->text($W, 'You are invited to the wedding of', 40, 5, 'Montserrat', 6.5, $p['accent'], ['upper' => true, 'spacing' => 0.25]),
        ], $this->wording($W, 48, $p, $romantic, 32), [$this->qr(106, 168, 26, $p['fg']), $this->at(96, 195, 46, 4, 'Show at the entrance', 'Montserrat', 5, $p['accent'], ['align' => 'center', 'upper' => true])]));

        $p = ['fg' => '#2f4a6e', 'accent' => '#5b7fa8', 'muted' => '#5d6b7c'];
        $t[] = $a5('Dusty Blue Elegance', 'floral', 'Reception to follow', ['color' => '#f7f9fc', 'border_color' => '#a9bfd8', 'border_width' => 0.4, 'border_inset' => 5], array_merge([
            $this->img('floral-corner-dustyblue', -4, -4, 66, 66),
            $this->img('floral-corner-dustyblue', 86, -4, 66, 66, ['rotation' => 90]),
        ], $this->wording($W, 62, $p, ['script' => 'Parisienne'] + $classic, 30), [$this->qr(59, 160, 30, $p['fg']), $this->noteText(193, $p['accent'])]));

        $p = ['fg' => '#7a3b22', 'accent' => '#c46a4a', 'muted' => '#8a6552'];
        $t[] = $this->make('Peach Blossom', 'floral', 210, 148, 'Celebrate love with us', ['color' => '#fffaf5'], array_merge([
            $this->img('floral-corner-peach', -8, -8, 92, 92),
            $this->img('floral-corner-peach', -8, 64, 92, 92, ['rotation' => -90]),
        ], array_map(fn ($e) => ['x' => $e['x'] + 70] + $e, $this->wording(140, 14, $p, $soft, 28, 6)), [$this->qr(170, 108, 30, $p['fg'])]));

        $p = ['fg' => '#7a2e47', 'accent' => '#c2185b', 'muted' => '#7a5a66'];
        $t[] = $a5('Cherry Blossom', 'floral', 'Under the blossoms, forever', ['color' => '#fff8f9'], array_merge([
            $this->img('cherry-blossom', 0, 0, 148, 74),
        ], $this->wording($W, 70, $p, $soft, 30), [$this->qr(59, 160, 30, $p['fg']), $this->noteText(193, $p['accent'])]));

        $p = ['fg' => '#4b2c5e', 'accent' => '#9b4f96', 'muted' => '#6d5a78'];
        $t[] = $a5('Orchid Grace', 'floral', 'Elegance in every bloom', ['color' => '#fbf9fc'], array_merge([
            $this->img('orchid-spray', 98, 6, 60, 100),
            $this->img('orchid-spray', -10, 112, 54, 90, ['rotation' => 180]),
        ], $this->wording($W, 40, $p, $romantic, 30, 22), [$this->qr(59, 158, 30, $p['fg']), $this->noteText(192, $p['accent'])]));

        $p = ['fg' => '#7a3b48', 'accent' => '#d07b86', 'muted' => '#8a6a6f'];
        $t[] = $a5('Falling Petals', 'floral', 'Love is in full bloom', ['color' => '#fffbfa', 'image' => '/invitation-assets/falling-petals.svg'], array_merge(
            [$this->text($W, 'Save the date', 40, 5, 'Montserrat', 6.5, $p['accent'], ['upper' => true, 'spacing' => 0.3])],
            $this->wording($W, 48, $p, $romantic, 32, 30), [$this->qr(59, 150, 30, $p['fg']), $this->noteText(183, $p['accent'])]));

        // ---- Greenery
        $p = ['fg' => '#2f4237', 'accent' => '#5f7d59', 'muted' => '#56665a'];
        $t[] = $a5('Greenery Wreath', 'greenery', 'Join us as we begin forever', ['color' => '#fbfcf8'], [
            $this->img('greenery-wreath', 29, 12, 90, 90),
            $this->text($W, "{{bride_name}}\n&\n{{groom_name}}", 37, 40, 'Great Vibes', 22, $p['fg'], ['pad' => 36, 'line' => 1.15]),
            $this->text($W, 'Dear {{guest_name}}, you are invited', 108, 7, 'Lora', 11, $p['fg'], ['italic' => true]),
            $this->text($W, '{{wedding_date}}', 118, 5, 'Montserrat', 8, $p['fg'], ['upper' => true, 'spacing' => 0.12]),
            $this->text($W, '{{wedding_time}} · {{venue}}', 124, 10, 'Lora', 10, $p['muted']),
            $this->text($W, '{{invitation_message}}', 136, 8, 'Lora', 9.5, $p['accent'], ['italic' => true]),
            $this->qr(59, 154, 30, $p['fg']), $this->noteText(188, $p['accent']),
        ]);

        $p = ['fg' => '#33463d', 'accent' => '#6d8575', 'muted' => '#5e6e64'];
        $t[] = $a5('Eucalyptus Minimal', 'greenery', 'Simple joys, forever', ['color' => '#f8faf7'], array_merge([
            $this->img('eucalyptus-branch', 14, 10, 120, 44),
            $this->img('eucalyptus-branch', 14, 166, 120, 44, ['rotation' => 180]),
        ], $this->wording($W, 56, $p, ['script' => 'Playfair Display', 'serif' => 'Lora', 'sans' => 'Montserrat'], 24), [$this->qr(63, 141, 22, $p['fg'])]));

        $p = ['fg' => '#2f3d2c', 'accent' => '#6f8569', 'muted' => '#5f6b5c'];
        $t[] = $a5('Sage Garland', 'greenery', 'With love and gratitude', ['color' => '#f6f7f2'], array_merge([
            $this->img('sage-garland', 4, 6, 140, 35),
        ], $this->wording($W, 46, $p, $hand, 30), [$this->qr(59, 148, 30, $p['fg']), $this->noteText(181, $p['accent']),
            $this->img('sage-garland', 4, 172, 140, 35, ['rotation' => 180])]));

        $p = ['fg' => '#3d4a2a', 'accent' => '#5f6d43', 'muted' => '#5b5a46'];
        $t[] = $a5('Olive Grove', 'boho', 'A rustic celebration', ['color' => '#efe6d6', 'border_color' => '#5f6d43', 'border_width' => 0.3, 'border_inset' => 5], array_merge([
            $this->img('olive-branch', 34, 10, 80, 30),
        ], $this->wording($W, 44, $p, $hand, 30), [$this->qr(59, 148, 30, $p['fg']), $this->noteText(181, $p['accent'])]));

        $p = ['fg' => '#1f4d4a', 'accent' => '#2f8a6f', 'muted' => '#4b6360'];
        $t[] = $a5('Tropical Palms', 'seasonal', 'Island vibes, forever love', ['color' => '#fffdf6'], array_merge([
            $this->img('palm-leaves', 84, -12, 76, 76, ['rotation' => 180]),
            $this->img('palm-leaves', -12, 146, 76, 76),
        ], $this->wording($W, 44, $p, $soft, 30), [$this->qr(99, 166, 28, $p['fg']), $this->at(88, 195, 50, 4, 'Show at the entrance', 'Montserrat', 5, $p['accent'], ['align' => 'center', 'upper' => true])]));

        // ---- Watercolor
        foreach ([
            ['Watercolor Blue', 'modern', 'watercolor-blue', ['fg' => '#2f4f72', 'accent' => '#5b84ad', 'muted' => '#5a6b7c'], $soft, 'Something blue, forever true'],
            ['Watercolor Blush', 'floral', 'watercolor-blush', ['fg' => '#7a3b48', 'accent' => '#c46b7a', 'muted' => '#8a6a6f'], $romantic, 'Love, laughter and happily ever after'],
            ['Watercolor Sage', 'greenery', 'watercolor-sage', ['fg' => '#33463d', 'accent' => '#6d8575', 'muted' => '#5e6e64'], $hand, 'Gather with us'],
        ] as [$name, $cat, $bgArt, $p, $f, $msg]) {
            $t[] = $a5($name, $cat, $msg, ['color' => '#ffffff', 'image' => '/invitation-assets/'.$bgArt.'.svg'], array_merge(
                [$this->text($W, 'The wedding of', 40, 5, 'Montserrat', 6.5, $p['accent'], ['upper' => true, 'spacing' => 0.3])],
                $this->wording($W, 48, $p, $f, 32, 18), [$this->qr(59, 150, 30, $p['fg']), $this->noteText(183, $p['accent'])]));
        }

        // ---- Gold geometry, arches, vintage
        $p = ['fg' => '#f3ecd6', 'accent' => '#d4b464', 'muted' => '#c8c2b0'];
        $t[] = $a5('Gold Hexagon', 'luxury', 'An evening of elegance', ['color' => '#12302a'], [
            $this->img('gold-hexagon-frame', 19, 12, 110, 110),
            $this->text($W, 'Together with their families', 40, 5, 'Cinzel', 6, $p['accent'], ['upper' => true, 'spacing' => 0.25, 'pad' => 30]),
            $this->text($W, "{{bride_name}}\n&\n{{groom_name}}", 48, 40, 'Great Vibes', 24, $p['fg'], ['pad' => 30, 'line' => 1.1]),
            $this->text($W, '{{guest_name}}', 128, 7, 'Cormorant Garamond', 13, $p['fg'], ['italic' => true]),
            $this->text($W, '{{wedding_date}}', 137, 5, 'Cinzel', 7.5, $p['accent'], ['spacing' => 0.12]),
            $this->text($W, '{{wedding_time}} · {{venue}}', 143, 10, 'Cormorant Garamond', 10, $p['muted']),
            $this->qr(61, 160, 26, '#12302a'), $this->noteText(189, $p['accent']),
        ]);

        $p = ['fg' => '#2d3b2d', 'accent' => '#b08d57', 'muted' => '#5a5f55'];
        $t[] = $a5('Gold Polygon Greenery', 'greenery', 'Two hearts, one love', ['color' => '#ffffff'], [
            $this->img('gold-polygon-greenery', 14, 6, 120, 168),
            $this->text($W, 'Save the date', 40, 5, 'Montserrat', 6.5, $p['accent'], ['upper' => true, 'spacing' => 0.3, 'pad' => 28]),
            $this->text($W, "{{bride_name}}\n&\n{{groom_name}}", 48, 40, 'Parisienne', 24, $p['fg'], ['pad' => 28, 'line' => 1.1]),
            $this->text($W, '{{guest_name}}', 92, 7, 'Lora', 11, $p['fg'], ['italic' => true, 'pad' => 28]),
            $this->text($W, '{{wedding_date}}', 102, 5, 'Montserrat', 7.5, $p['fg'], ['upper' => true, 'pad' => 28]),
            $this->text($W, '{{wedding_time}} · {{venue}}', 108, 10, 'Lora', 9, $p['muted'], ['pad' => 30]),
            $this->text($W, '{{invitation_message}}', 120, 9, 'Lora', 9, $p['accent'], ['italic' => true, 'pad' => 30]),
            $this->qr(61, 178, 26, $p['fg']),
        ]);

        $p = ['fg' => '#3b2f22', 'accent' => '#b08d57', 'muted' => '#6b5d4b'];
        $t[] = $a5('Golden Arch', 'luxury', 'Reception and dinner to follow', ['color' => '#fbf7ef'], [
            $this->img('gold-arch-frame', 19, 8, 110, 154),
            $this->text($W, 'Together with their families', 48, 5, 'Montserrat', 6.5, $p['accent'], ['upper' => true, 'spacing' => 0.3, 'pad' => 28]),
            $this->text($W, "{{bride_name}}\n&\n{{groom_name}}", 58, 42, 'Great Vibes', 26, $p['fg'], ['pad' => 28, 'line' => 1.1]),
            $this->text($W, '{{guest_name}}', 104, 7, 'Cormorant Garamond', 13, $p['fg'], ['italic' => true, 'pad' => 28]),
            $this->text($W, '{{wedding_date}}', 114, 5, 'Montserrat', 7.5, $p['fg'], ['upper' => true, 'spacing' => 0.1, 'pad' => 28]),
            $this->text($W, '{{wedding_time}} · {{venue}}', 120, 12, 'Cormorant Garamond', 10.5, $p['muted'], ['pad' => 28]),
            $this->text($W, '{{invitation_message}}', 136, 10, 'Cormorant Garamond', 9.5, $p['accent'], ['italic' => true, 'pad' => 28]),
            $this->qr(61, 168, 26, $p['fg']), $this->noteText(197, $p['accent']),
        ]);

        $p = ['fg' => '#7a3e26', 'accent' => '#c2603d', 'muted' => '#7a5a4a'];
        $t[] = $a5('Terracotta Arch Boho', 'boho', 'Barefoot, boho and in love', ['color' => '#f6ece2'], [
            $this->img('terracotta-arch-frame', 19, 8, 110, 154),
            $this->img('pampas-boho', -6, 112, 64, 80),
            $this->text($W, 'Save the date', 46, 5, 'Montserrat', 6.5, $p['accent'], ['upper' => true, 'spacing' => 0.3, 'pad' => 28]),
            $this->text($W, "{{bride_name}}\n&\n{{groom_name}}", 56, 42, 'Dancing Script', 26, $p['fg'], ['pad' => 28, 'line' => 1.1]),
            $this->text($W, '{{guest_name}}', 102, 7, 'Lora', 12, $p['fg'], ['italic' => true, 'pad' => 28]),
            $this->text($W, '{{wedding_date}}', 112, 5, 'Montserrat', 7.5, $p['fg'], ['upper' => true, 'pad' => 28]),
            $this->text($W, '{{wedding_time}} · {{venue}}', 118, 12, 'Lora', 9.5, $p['muted'], ['pad' => 30]),
            $this->text($W, '{{invitation_message}}', 134, 10, 'Lora', 9, $p['accent'], ['italic' => true, 'pad' => 30]),
            $this->qr(61, 168, 26, $p['fg']), $this->noteText(197, $p['accent']),
        ]);

        $p = ['fg' => '#5c3b26', 'accent' => '#a8744e', 'muted' => '#7a6252'];
        $t[] = $a5('Pampas Dream', 'boho', 'Wild hearts, gentle love', ['color' => '#efe4d6'], array_merge([
            $this->img('pampas-boho', 44, 4, 60, 75),
        ], $this->wording($W, 80, $p, $hand, 26, 14, false), [$this->qr(59, 152, 30, $p['fg']), $this->noteText(185, $p['accent'])]));

        $p = ['fg' => '#4a3520', 'accent' => '#b08d57', 'muted' => '#6b5a45'];
        $t[] = $a5('Vintage Ornate', 'vintage', 'Formal attire requested', ['color' => '#fdf8ee'], array_merge([
            $this->img('vintage-ornate-frame', 4, 7, 140, 196),
            $this->text($W, 'Together with their families', 26, 5, 'Cinzel', 6.5, $p['accent'], ['spacing' => 0.25, 'pad' => 18]),
        ], $this->wording($W, 34, $p, $romantic, 30, 18), [
            $this->img('gold-flourish-divider', 44, 126, 60, 9),
            $this->qr(60, 142, 28, $p['fg']), $this->noteText(174, $p['accent']),
        ]));

        $p = ['fg' => '#3a3a3a', 'accent' => '#8a6a3a', 'muted' => '#5a5a5a'];
        $t[] = $a5('Marble & Gold', 'luxury', 'Cocktails and dinner to follow', ['color' => '#f7f6f3', 'image' => '/invitation-assets/marble-white.svg', 'border_color' => '#b08d57', 'border_width' => 0.5, 'border_inset' => 6], array_merge([
            $this->img('gold-rings', 59, 14, 30, 21),
        ], $this->wording($W, 40, $p, ['script' => 'Great Vibes', 'serif' => 'Cormorant Garamond', 'sans' => 'Cinzel'], 32), [
            $this->img('gold-flourish-divider', 44, 120, 60, 9),
            $this->qr(59, 150, 30, $p['fg']), $this->noteText(183, $p['accent']),
        ]));

        $p = ['fg' => '#3d3530', 'accent' => '#d07a55', 'muted' => '#6b625b'];
        $t[] = $a5('Pastel Terrazzo', 'modern', 'Colour, joy and forever', ['color' => '#fbf7f1', 'image' => '/invitation-assets/terrazzo-pastel.svg'], array_merge([
            $this->shape('rect', 16, 22, 116, 166, ['fill' => '#ffffff', 'radius' => 3, 'opacity' => 0.94]),
            $this->text($W, 'We are getting married', 32, 5, 'Montserrat', 6.5, $p['accent'], ['upper' => true, 'spacing' => 0.3]),
        ], $this->wording($W, 40, $p, ['script' => 'Playfair Display', 'serif' => 'Lora', 'sans' => 'Montserrat'], 24, 22), [$this->qr(60, 146, 28, $p['fg']), $this->noteText(178, $p['accent'])]));

        $p = ['fg' => '#4a3a3a', 'accent' => '#b08d57', 'muted' => '#6a5a5a'];
        $t[] = $a5('Botanical Line', 'minimal', 'Simply, beautifully, together', ['color' => '#fffefb'], array_merge([
            $this->img('botanical-line-art-gold', 49, 8, 50, 50),
        ], $this->wording($W, 62, $p, ['script' => 'Playfair Display', 'serif' => 'Lora', 'sans' => 'Montserrat'], 22), [$this->qr(59, 156, 30, $p['fg']), $this->noteText(189, $p['accent'])]));

        // ---- Cultural
        $p = ['fg' => '#f4ecd8', 'accent' => '#d4af6a', 'muted' => '#cfc6b2'];
        $t[] = $a5('Moroccan Nights', 'islamic', 'Nikah followed by Walima dinner', ['color' => '#0e2a3b'], [
            $this->img('moroccan-arch', 24, 6, 100, 150),
            $this->text($W, 'بِسْمِ ٱللَّٰهِ', 56, 8, 'Amiri', 13, $p['accent'], ['pad' => 30]),
            $this->text($W, '{{bride_name}} & {{groom_name}}', 66, 22, 'Amiri', 20, $p['fg'], ['bold' => true, 'pad' => 30]),
            $this->text($W, '{{guest_name}}', 92, 7, 'Amiri', 12, $p['fg'], ['italic' => true, 'pad' => 30]),
            $this->text($W, '{{wedding_date}}', 102, 5, 'Cinzel', 7.5, $p['accent'], ['spacing' => 0.1, 'pad' => 30]),
            $this->text($W, '{{wedding_time}} · {{venue}}', 108, 12, 'Amiri', 10, $p['muted'], ['pad' => 30]),
            $this->text($W, '{{invitation_message}}', 124, 12, 'Amiri', 9, $p['accent'], ['pad' => 32]),
            $this->qr(60, 164, 28, '#0e2a3b'), $this->noteText(195, $p['accent']),
        ]);

        $p = ['fg' => '#7c2d12', 'accent' => '#c2410c', 'muted' => '#7a4a32'];
        $t[] = $a5('Marigold Mehndi', 'indian', 'Mehndi, music and celebration', ['color' => '#fff4e0'], array_merge([
            $this->img('mandala-marigold', -30, 50, 208, 208, ['opacity' => 0.12]),
            $this->img('mandala-marigold', 54, 8, 40, 40),
        ], $this->wording($W, 52, $p, ['script' => 'Great Vibes', 'serif' => 'Lora', 'sans' => 'Cinzel'], 32), [$this->qr(59, 148, 30, $p['fg']), $this->noteText(181, $p['accent'])]));

        $p = ['fg' => '#f6e7c1', 'accent' => '#d4af6a', 'muted' => '#e0cfa8'];
        $t[] = $a5('Royal Mandala', 'indian', 'Shubh Vivah · A royal celebration', ['color' => '#4a0d1a', 'border_color' => '#d4af6a', 'border_width' => 0.5, 'border_inset' => 5], array_merge([
            $this->img('mandala-gold', -20, 40, 188, 188, ['opacity' => 0.18]),
            $this->img('mandala-gold', 56, 10, 36, 36),
        ], $this->wording($W, 50, $p, ['script' => 'Great Vibes', 'serif' => 'Cormorant Garamond', 'sans' => 'Cinzel'], 32), [$this->qr(59, 148, 30, '#4a0d1a'), $this->noteText(181, $p['accent'])]));

        $p = ['fg' => '#1f2937', 'accent' => '#c2410c', 'muted' => '#4b5563'];
        $t[] = $a5('Kitenge Pride', 'african', 'Karibu tusherehekee pamoja', ['color' => '#fffaf0'], array_merge([
            $this->img('kitenge-band', 0, 0, 148, 14.8, ['fit' => 'cover']),
            $this->img('kitenge-band', 0, 195.2, 148, 14.8, ['fit' => 'cover']),
            $this->text($W, 'Karibu · Harusi', 24, 5, 'Montserrat', 7, '#065f46', ['upper' => true, 'spacing' => 0.3, 'bold' => true]),
        ], $this->wording($W, 32, $p, ['script' => 'Cinzel', 'serif' => 'Lora', 'sans' => 'Montserrat'], 24), [$this->qr(59, 150, 30, $p['fg']), $this->noteText(183, '#065f46')]));

        // ---- Seasonal & fun
        $p = ['fg' => '#1f4e5f', 'accent' => '#1f7a8c', 'muted' => '#4a6670'];
        $t[] = $a5('Seaside Vows', 'seasonal', 'Toes in the sand, ring on the hand', ['color' => '#fffdf7'], array_merge(
            [$this->text($W, 'Beach wedding', 18, 5, 'Montserrat', 6.5, $p['accent'], ['upper' => true, 'spacing' => 0.3])],
            $this->wording($W, 26, $p, $soft, 30), [$this->qr(59, 116, 28, $p['fg']), $this->noteText(146, $p['accent']), $this->img('beach-waves', 0, 158, 148, 52, ['fit' => 'cover'])]));

        $p = ['fg' => '#1e3a5f', 'accent' => '#5b84ad', 'muted' => '#4f6175'];
        $t[] = $a5('Winter Snow', 'seasonal', 'Warm hearts on a winter day', ['color' => '#f3f8fd', 'image' => '/invitation-assets/snowflakes.svg'], array_merge(
            [$this->text($W, 'A winter wedding', 60, 5, 'Montserrat', 6.5, $p['accent'], ['upper' => true, 'spacing' => 0.3])],
            $this->wording($W, 68, $p, ['script' => 'Parisienne', 'serif' => 'Lora', 'sans' => 'Cinzel'], 30), [$this->qr(61, 166, 26, $p['fg']), $this->noteText(195, $p['accent'])]));

        $p = ['fg' => '#fdf6e3', 'accent' => '#f3d58a', 'muted' => '#cfc8b8'];
        $t[] = $a5('Under the Lights', 'modern', 'Dinner, drinks and dancing under the stars', ['color' => '#1c1f2b'], array_merge([
            $this->img('string-lights', 0, 0, 148, 30, ['fit' => 'cover']),
        ], $this->wording($W, 46, $p, $romantic, 32), [$this->qr(59, 150, 30, '#1c1f2b'), $this->noteText(183, $p['accent'])]));

        $p = ['fg' => '#7a2e47', 'accent' => '#e76f8a', 'muted' => '#7a5a66'];
        $t[] = $a5('Hearts & Confetti', 'modern', "Let's party!", ['color' => '#fffafb', 'image' => '/invitation-assets/hearts-confetti.svg'], array_merge(
            [$this->text($W, "We're getting married!", 62, 6, 'Montserrat', 8, $p['accent'], ['upper' => true, 'spacing' => 0.2, 'bold' => true])],
            $this->wording($W, 70, $p, $hand, 30), [$this->qr(63, 156, 22, $p['fg'])]));

        // ---- With photo (placeholder art; replace with the couple's photo in the editor)
        $p = ['fg' => '#3b2f22', 'accent' => '#b08d57', 'muted' => '#6b5d4b'];
        $t[] = $a5('Photo Hero', 'photo', 'Celebrate with us', ['color' => '#fbf7ef'], array_merge([
            $this->photo('photo-placeholder-warm', 0, 0, 148, 100),
        ], $this->wording($W, 104, $p, $romantic, 24, 12, false), [$this->qr(61, 168, 24, $p['fg']), $this->noteText(194, $p['accent'])]));

        $p = ['fg' => '#2f3d2c', 'accent' => '#6f8569', 'muted' => '#5f6b5c'];
        $t[] = $a5('Arch Portrait', 'photo', 'Our forever starts here', ['color' => '#f6f7f2'], array_merge([
            $this->photo('photo-placeholder-warm', 34, 12, 80, 96, 'arch'),
            $this->img('sage-garland', 24, 100, 100, 25),
        ], $this->wording($W, 124, $p, $hand, 22, 12, false), [$this->qr(122, 182, 20, $p['fg'])]));

        $p = ['fg' => '#2f4237', 'accent' => '#5f7d59', 'muted' => '#56665a'];
        $t[] = $a5('Circle & Wreath', 'photo', 'Love grows here', ['color' => '#fbfcf8'], array_merge([
            $this->photo('photo-placeholder-cool', 46, 18, 56, 56, 'circle'),
            $this->img('greenery-wreath', 31, 3, 86, 86),
        ], $this->wording($W, 92, $p, $romantic, 26, 12, false), [$this->qr(61, 160, 26, $p['fg']), $this->noteText(189, $p['accent'])]));

        $p = ['fg' => '#4a3a2a', 'accent' => '#a8744e', 'muted' => '#6b5a45'];
        $t[] = $a5('Polaroid Love', 'photo', 'Our story, your invitation', ['color' => '#efe6d8'], array_merge([
            $this->shape('rect', 24, 12, 100, 112, ['fill' => '#ffffff', 'stroke' => '#e3dccf', 'stroke_width' => 0.3, 'rotation' => -4]),
            $this->photo('photo-placeholder-warm', 30, 17, 88, 84, 'rect', ['rotation' => -4]),
            $this->at(28, 104, 92, 14, '{{bride_name}} & {{groom_name}}', 'Dancing Script', 18, '#3b2f22', ['align' => 'center', 'rotation' => -4]),
            $this->text($W, 'Dear {{guest_name}}, you are invited', 132, 7, 'Lora', 11, $p['fg'], ['italic' => true]),
            $this->text($W, '{{wedding_date}}', 142, 5, 'Montserrat', 8, $p['fg'], ['upper' => true, 'spacing' => 0.12]),
            $this->text($W, '{{wedding_time}} · {{venue}}', 148, 10, 'Lora', 9.5, $p['muted']),
            $this->qr(62, 166, 24, $p['fg']), $this->noteText(192, $p['accent']),
        ]));

        $p = ['fg' => '#ffffff', 'accent' => '#f3e3c3', 'muted' => '#e8e8e8'];
        $t[] = $a5('Full Photo Overlay', 'photo', 'Join us for the celebration', ['color' => '#222222'], array_merge([
            $this->photo('photo-placeholder-cool', 0, 0, 148, 210),
            $this->shape('rect', 0, 0, 148, 210, ['fill' => '#000000', 'opacity' => 0.42]),
            $this->text($W, 'Save the date', 40, 5, 'Montserrat', 7, $p['accent'], ['upper' => true, 'spacing' => 0.35]),
        ], $this->wording($W, 48, $p, $romantic, 34), [$this->qr(59, 150, 30, '#111111'), $this->noteText(183, $p['accent'])]));

        $p = ['fg' => '#2b2b2b', 'accent' => '#b08d57', 'muted' => '#5b5650'];
        $t[] = $this->make('Photo Split', 'photo', 210, 148, 'Reception to follow', ['color' => '#fffdf8'], array_merge([
            $this->photo('photo-placeholder-warm', 0, 0, 92, 148),
        ], array_map(fn ($e) => ['x' => $e['x'] + 88] + $e, $this->wording(122, 16, $p, $romantic, 26, 6)), [$this->qr(136, 106, 28, $p['fg'])]));

        $p = ['fg' => '#3f2d56', 'accent' => '#8b6bb8', 'muted' => '#5f5370'];
        $t[] = $this->make('Photo Square', 'photo', 150, 150, 'Save the date', ['color' => '#fbf9fd'], [
            $this->photo('photo-placeholder-landscape', 0, 0, 150, 76),
            $this->text(150, '{{bride_name}} & {{groom_name}}', 80, 14, 'Parisienne', 24, $p['fg'], ['pad' => 8]),
            $this->at(10, 98, 90, 6, '{{guest_name}}', 'Lora', 11, $p['fg'], ['italic' => true]),
            $this->at(10, 106, 90, 5, '{{wedding_date}}', 'Montserrat', 7.5, $p['fg'], ['bold' => true, 'upper' => true]),
            $this->at(10, 112, 90, 10, '{{wedding_time}} · {{venue}}', 'Lora', 9, $p['muted']),
            $this->at(10, 124, 90, 12, '{{invitation_message}}', 'Lora', 9, $p['accent'], ['italic' => true]),
            $this->qr(108, 100, 32, $p['fg']),
            $this->at(100, 134, 46, 4, 'Show at the entrance', 'Montserrat', 5, $p['accent'], ['align' => 'center', 'upper' => true]),
        ]);

        return $t;
    }
}
