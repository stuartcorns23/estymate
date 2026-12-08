<?php

namespace App\Support;

use App\Models\Business;

/**
 * How an email looks: the name, colours and logo along the top, and the details in its footer.
 *
 * Emails a business sends to its clients use that business's invoice design (logo and colours),
 * so they match the PDF attached. Emails from Estymate itself, like password resets, use Estymate's.
 */
class EmailBrand
{
    public const ESTYMATE_NAVY = '#071B49';

    public const ESTYMATE_BLUE = '#0875E8';

    public const ESTYMATE_TURQUOISE = '#10CFC3';

    /**
     * @param  array{data: string, mime: string, width: int, height: int}|null  $logo  The logo's bytes, embedded in the email.
     * @param  list<string>  $footer  Lines of contact details under the email.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $colour,
        public readonly string $accent,
        public readonly ?array $logo = null,
        public readonly array $footer = [],
        public readonly bool $isEstymate = false,
    ) {}

    public static function estymate(): self
    {
        $icon = public_path('icons/icon-192.png');

        return new self(
            name: (string) config('app.name', 'Estymate'),
            colour: self::ESTYMATE_NAVY,
            accent: self::ESTYMATE_BLUE,
            logo: is_file($icon) ? ['data' => (string) file_get_contents($icon), 'mime' => 'image/png', 'width' => 40, 'height' => 40] : null,
            isEstymate: true,
        );
    }

    public static function forBusiness(Business $business, ?DocumentDesign $design = null): self
    {
        $design ??= DocumentDesign::forBusiness($business);

        $logo = null;
        if ($design->logo && preg_match('#^data:(image/(?:png|jpe?g|gif));base64,(.+)$#s', $design->logo, $matches)) {
            [$width, $height] = $design->logoSize(200, 64);
            $logo = ['data' => (string) base64_decode($matches[2]), 'mime' => $matches[1], 'width' => $width, 'height' => $height];
        }

        $address = implode(', ', array_filter([
            $business->address_line_1,
            $business->address_line_2,
            $business->city,
            $business->county,
            $business->postcode,
        ]));

        $contact = implode('  ·  ', array_filter([
            $business->email,
            $business->phone,
            $business->website ? preg_replace('#^https?://#i', '', rtrim($business->website, '/')) : null,
        ]));

        return new self(
            name: (string) $business->name,
            colour: $design->colour,
            accent: $design->accent,
            logo: $logo,
            footer: array_values(array_filter([$address, $contact])),
        );
    }

    /**
     * Text colour for the button, readable on the accent colour.
     */
    public function onAccent(): string
    {
        return DocumentDesign::textOn($this->accent);
    }

    /**
     * The brand colour, darkened if needed so it can be used for text on white.
     */
    public function colourText(): string
    {
        return DocumentDesign::readableOnWhite($this->colour);
    }

    /**
     * The accent colour, darkened if needed so links on white stay readable.
     */
    public function accentText(): string
    {
        return DocumentDesign::readableOnWhite($this->accent);
    }

    /**
     * A pale version of the brand colour for panel backgrounds.
     */
    public function tint(float $amount = 0.06): string
    {
        return DocumentDesign::tint($this->colour, $amount);
    }

    /**
     * Turn a plain-text message into paragraphs of safe HTML, with links made clickable.
     * Lines containing any of $skipUrls are left out, because a button already links there.
     *
     * @param  list<string>  $skipUrls
     * @return list<string>
     */
    public static function paragraphs(string $text, array $skipUrls = []): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return collect(preg_split('/\n\s*\n/', trim($text)) ?: [])
            ->map(function (string $paragraph) use ($skipUrls) {
                $lines = collect(explode("\n", $paragraph))
                    ->reject(fn (string $line) => collect($skipUrls)->contains(fn (string $url) => $url !== '' && str_contains($line, $url)))
                    ->map(fn (string $line) => self::linkify(e(trim($line))));

                return $lines->filter(fn (string $line) => $line !== '')->implode('<br>');
            })
            ->filter(fn (string $paragraph) => $paragraph !== '')
            ->values()
            ->all();
    }

    /**
     * Make web addresses in already-escaped text into links.
     */
    private static function linkify(string $escaped): string
    {
        return (string) preg_replace_callback(
            '#\bhttps?://[^\s<]+[^\s<.,;:!?)\]\'"]#i',
            fn (array $match) => '<a href="'.$match[0].'" style="color: inherit; text-decoration: underline;">'.$match[0].'</a>',
            $escaped,
        );
    }
}
