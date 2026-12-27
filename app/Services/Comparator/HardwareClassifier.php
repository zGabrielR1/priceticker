<?php

namespace App\Services\Comparator;

/**
 * Reads the category, the main specs and the manufacturer part number from a store
 * title. Store searches mix in cables, brackets and whole computers, so a title must
 * start as the component itself to count.
 */
class HardwareClassifier
{
    /** @var array<string, array{0: string, 1: string}> What a title must start with, and must contain. */
    private const array RULES = [
        'gpu' => ['~^(?:placa (?:de )?(?:v[ií]deo|gr[aá]fica)|vga|gpu|geforce|radeon)~iu', '~\b(?:rtx|gtx|gt|rx|arc|quadro|radeon|geforce|h\d00)\b|\b(?:rtx|gtx|rx)\d~iu'],
        'processor' => ['~^(?:processador|cpu)\b~iu', '~ryzen|core|intel|amd|athlon|pentium|celeron|xeon|epyc|threadripper~iu'],
        'motherboard' => ['~^(?:placa[- ]?m[aã]e|motherboard)~iu', '~.~'],
        'ram' => ['~^(?:kit (?:de )?)?(?:mem[oó]ria|m[oó]dulo de mem[oó]ria)~iu', '~ddr ?[2-6]~iu'],
        'ssd' => ['~^(?:hd )?(?:ssd|hd|nvme|disco r[ií]gido|disco s[oó]lido)\b~iu', '~\d ?[gt]b~iu'],
        'psu' => ['~^fonte\b~iu', '~\d{3,4} ?w~iu'],
    ];

    private const string NOT_A_COMPONENT = '~\b(?:gaveta|case|adaptador|enclosure|dock|riser|notebook gamer|computador|pc gamer|carregador|estabilizador|colmeia|cart[aã]o|pen ?drive|usad[oa]|seminov[oa]|recondicionad[oa]|refurbished)\b~iu';

    private const string PORTABLE = '~extern[oa]|port[aá]til|portable|\busb\b~iu';

    private const array BRANDS = [
        'ASRock', 'ASUS', 'Gigabyte', 'MSI', 'Galax', 'Zotac', 'Palit', 'PNY', 'PCYes', 'Inno3D', 'Gainward', 'Sapphire',
        'PowerColor', 'XFX', 'Biostar', 'Intel', 'AMD', 'Corsair', 'Kingston', 'Crucial', 'Samsung', 'Western Digital', 'WD',
        'Seagate', 'Adata', 'A-DATA', 'XPG', 'G.Skill', 'Patriot', 'Lexar', 'Hikvision', 'SanDisk', 'Toshiba', 'Cooler Master',
        'SK Hynix', 'Micron', 'Synology', 'Hiksemi', 'KingDian', 'Keepdata', 'Up Gamer', 'Hawking', 'OxyBR', 'Rhadium', 'Afox',
        'Bluecase', 'Multilaser', 'Redragon', 'Rise Mode', 'Husky', 'Goldentec', 'Synex', 'Colorful', 'Supermicro', 'Team Group', 'Netac',
    ];

    /** Chips whose memory sizes differ in price and speed, so each size is a model. */
    private const array SOLD_IN_TWO_SIZES = [
        'RTX 5060 Ti', 'RTX 4060 Ti', 'RTX 3080', 'RTX 3060', 'RTX 3050', 'RTX 2060', 'GTX 1650', 'GTX 1060', 'GTX 1050', 'GT 1030', 'GT 730', 'GT 740',
        'RX 9060 XT', 'RX 7600 XT', 'RX 6500 XT', 'RX 580', 'RX 570', 'RX 560', 'RX 550',
    ];

    /** Other spellings stores use for a brand in the list. */
    private const array SAME_BRAND = ['WD' => 'Western Digital', 'A-DATA' => 'Adata'];

    public function category(string $title, ?string $expected): ?string
    {
        if ($expected === null || ! isset(self::RULES[$expected])) {
            return null;
        }
        [$start, $contains] = self::RULES[$expected];
        $title = trim($title);

        return preg_match($start, $title) && preg_match($contains, $title) && ! preg_match(self::NOT_A_COMPONENT, $title)
            ? $expected : null;
    }

    /** The category of a title from a file that mixes everything a store sells. */
    public function anyCategory(string $title): ?string
    {
        foreach (array_keys(self::RULES) as $category) {
            if ($this->category($title, $category) !== null) {
                return $category;
            }
        }

        return null;
    }

    public function brand(string $title, ?string $given): ?string
    {
        foreach ([$given, $title] as $text) {
            foreach (self::BRANDS as $brand) {
                if ($text !== null && preg_match('~(?<![a-z0-9])'.preg_quote($brand, '~').'(?![a-z0-9])~iu', $text)) {
                    return self::SAME_BRAND[$brand] ?? $brand;
                }
            }
        }
        $given = trim((string) $given);

        return $given === '' || preg_match('~^(?:outros|oem|gen[eé]rico|n/?a)$~iu', $given) ? null : mb_substr($given, 0, 80);
    }

    /** @return array<string, string> */
    public function specs(string $title, string $category): array
    {
        $specs = match ($category) {
            'gpu' => $this->gpu($title),
            'processor' => $this->processor($title),
            'motherboard' => [
                'socket' => $this->socket($title),
                'chipset' => $this->find('~\b([ABHQXZ]\d{2,3}E?)M?(?![0-9])~i', $title, strtoupper(...)),
                'ddr' => $this->ddr($title),
            ],
            'ram' => [
                'ddr' => $this->ddr($title),
                'capacity' => $this->capacity($title),
                'use' => preg_match('~notebook|sodimm|so-dimm|laptop~i', $title) ? 'Notebook' : 'Desktop',
            ],
            'ssd' => [
                'type' => match (true) {
                    ! preg_match('~ssd|s[oó]lido|nvme~iu', $title) => preg_match(self::PORTABLE, $title) ? 'HD externo' : 'HD',
                    (bool) preg_match(self::PORTABLE, $title) => 'SSD externo',
                    (bool) preg_match('~nvme|pcie|pci-e|\bnv[123]\b~i', $title) => 'SSD NVMe',
                    // A drive in the M.2 format that does not say SATA is an NVMe one.
                    preg_match('~\bm\.?2\b~i', $title) && ! preg_match('~\bsata~i', $title) => 'SSD NVMe',
                    default => 'SSD SATA',
                },
                'capacity' => $this->capacity($title),
            ],
            'psu' => [
                'watts' => $this->find('~(\d{3,4}) ?w(?:atts?)?\b~i', $title, fn (string $watts): string => ltrim($watts, '0').' W'),
                'rating' => $this->find('~80 ?(?:\+|plus)[ -]*(white|bronze|silver|gold|platinum|titanium)?~i', $title, fn (string $grade): string => trim('80 Plus '.ucfirst(strtolower($grade)))),
            ],
            default => [],
        };

        return array_filter($specs, fn (?string $value): bool => $value !== null && $value !== '');
    }

    /**
     * The name shared by the versions of every maker, such as "RTX 5060" or "Ryzen 5 5600",
     * or null when the title does not say it clearly.
     */
    public function model(string $title, string $category): ?string
    {
        $specs = $this->specs($title, $category);

        return match ($category) {
            'gpu' => isset($specs['model']) ? $specs['model'].(in_array($specs['model'], self::SOLD_IN_TWO_SIZES, true) && isset($specs['memory']) ? ' '.$specs['memory'] : '') : null,
            'processor' => $this->processorModel($title),
            'motherboard' => $specs['chipset'] ?? null,
            'ram' => isset($specs['ddr'], $specs['capacity']) ? $specs['ddr'].' '.$specs['capacity'].($specs['use'] === 'Notebook' ? ' para notebook' : '') : null,
            'ssd' => isset($specs['capacity']) ? $specs['type'].' '.$specs['capacity'] : null,
            'psu' => isset($specs['watts']) ? trim($specs['watts'].' '.($specs['rating'] ?? 'sem selo informado')) : null,
            default => null,
        };
    }

    /**
     * The manufacturer part number, normalised, or null when the title has no token
     * that is clearly one. A wrong match would compare two different products, so
     * anything that also reads as a spec is refused.
     */
    public function partNumber(string $title): ?string
    {
        preg_match_all('~(?<![\w/.-])[a-z0-9][a-z0-9/._-]{6,}~iu', $title, $matches);
        foreach (array_reverse($matches[0]) as $token) {
            $plain = strtoupper((string) preg_replace('~[^a-z0-9]~i', '', $token));
            if (strlen($plain) < 7 || strlen($plain) > 30 || preg_match_all('~\d~', $plain) < 2 || preg_match_all('~[A-Z]~', $plain) < 2) {
                continue;
            }
            $isSpec = preg_match('~^(?:P?C?DDR\d|LGA|GDDR|PCI|SATA|USB|HDMI|M2|NVME|ATX|MATX|MICROATX|SOCKET|RTX|GTX|RX\d|RYZEN|CORE|GEFORCE|RADEON|WIFI|BLUETOOTH|RADIATOR|80PLUS|I[3579]\d|CL\d)~', $plain)
                || preg_match('~^[\d.X]+(?:MHZ|GHZ|GB|TB|MB|MBS|GBS|GBPS|MTS|BITS?|W|WATTS|MM|CM|RPM|V|PINOS|NUCLEOS|THREADS|GB\d*X?\d*GB|CORES?)$~', $plain)
                || preg_match('~\d(?:GB|TB)\d?X\d|MHZ|MB/?S|GHZ|RPM$|\d+BITS?~', $plain)
                // A chip name is shared by every card that uses it, so it identifies none.
                || preg_match('~^(?:PC\d+|[A-Z]*(?:RTX|GTX|GT|RX)\d{3,4}(?:TI|XT|XTX|SUPER)?)$~', $plain);
            if (! $isSpec) {
                return $plain;
            }
        }

        return null;
    }

    /** @return array<string, ?string> */
    private function gpu(string $title): array
    {
        $model = null;
        // Some stores write "GeForce 5070 Ti" and leave the RTX out.
        $title = (string) preg_replace('~\b(?:geforce|nvidia) (?=[2-5]0[5-9]0\b)~i', 'GeForce RTX ', $title);
        if (preg_match('~\b(RTX(?: PRO)?|GTX|GT|RX|ARC)[ -]?([AB]?\d{3,4})[ -]?(TI SUPER|TI|SUPER|XTX|XT|GRE)?(?![a-z0-9])~iu', $title, $match)) {
            $suffix = strtoupper($match[3] ?? '');
            $model = trim(str_replace('ARC', 'Arc', strtoupper($match[1])).' '.strtoupper($match[2]).' '.str_replace(['TI', 'SUPER'], ['Ti', 'Super'], $suffix));
        }

        return [
            'maker' => match (true) {
                (bool) preg_match('~\brx ?\d|radeon|\bamd\b~i', $title) => 'AMD',
                (bool) preg_match('~\barc\b~i', $title) => 'Intel',
                (bool) preg_match('~rtx|gtx|\bgt\b|geforce|nvidia|quadro~i', $title) => 'NVIDIA',
                default => null,
            },
            'model' => $model,
            'memory' => $this->find('~(?<![\d.])(\d{1,3}) ?GB?(?![a-z/])~i', $title, fn (string $size): string => $size.' GB'),
        ];
    }

    /** @return array<string, ?string> */
    private function processor(string $title): array
    {
        $family = $this->find('~\b(ryzen ?(?:threadripper|[3579])|(?:core )?ultra ?[3579]|i[3579](?=[ -]?\d|\b)|athlon|pentium|celeron|xeon|epyc)~i', $title, function (string $name): string {
            $name = strtolower((string) preg_replace('~^core ~i', '', $name));

            return match (true) {
                str_starts_with($name, 'ryzen') => 'Ryzen '.ucfirst(trim(substr($name, 5))),
                str_starts_with($name, 'ultra') => 'Core Ultra '.trim(substr($name, 5)),
                (bool) preg_match('~^i\d$~', $name) => 'Core '.$name,
                $name === 'epyc' => 'EPYC',
                default => ucfirst($name),
            };
        });

        return [
            'maker' => match (true) {
                (bool) preg_match('~ryzen|athlon|epyc|\bamd\b~i', $title) => 'AMD',
                (bool) preg_match('~intel|core|pentium|celeron|xeon~i', $title) => 'Intel',
                default => null,
            },
            'family' => $family,
            'socket' => $this->socket($title),
        ];
    }

    private function processorModel(string $title): ?string
    {
        $patterns = [
            '~\bryzen ?(threadripper(?: pro)?|[3579])(?: pro)?[ -]+(\d{3,4}(?:X3D2?|XT|X|GT|GE|G|F|WX|E)?)(?![a-z0-9])~i' => 'Ryzen ',
            '~\bultra ?([3579])[ -]+(?:processor )?(\d{3}(?:KF|KS|K|F|T)?)(?![a-z0-9])~i' => 'Core Ultra ',
            '~\b(i[3579])[ -]*(\d{3,5}(?:KS|KF|K|F|T|XE|X|S)?)(?![a-z0-9ª])~i' => 'Core ',
            '~\b(athlon|pentium|celeron)(?: gold| dual[- ]core| silver)?[ -]+(G?\d{3,4}[GTE]{0,2})(?![a-z0-9])~i' => '',
            '~\b(xeon (?:gold|silver|bronze|platinum))[ -]+(\d{4}[A-Z]?)(?![a-z0-9])~i' => '',
            '~\b(xeon)(?: processor)?[ -]+((?:E\d?[ -])?[EWX]?\d{4}[A-Z]?(?: ?v\d)?)(?![a-z0-9])~i' => '',
        ];
        foreach ($patterns as $pattern => $family) {
            if (preg_match($pattern, $title, $match)) {
                $line = strtolower($match[1]);

                return $family.(str_starts_with($line, 'i') ? $line : ucwords($line)).($family === 'Core ' ? '-' : ' ').strtoupper(str_replace(' ', '-', $match[2]));
            }
        }

        return null;
    }

    private function socket(string $title): ?string
    {
        if (preg_match('~\b(AM[45]|sTR5|sWRX8|TR4)\b~i', $title, $match)) {
            return strtoupper($match[1]);
        }

        // Stores write LGA 1700, LGA1700 and 1700p for the same socket.
        return preg_match('~(?:LGA *|FCLGA *|(?<!\d))(1150|1151|1155|1156|1200|1700|1851|2011|2066)(?=p?\b)~i', $title, $match)
            ? 'LGA '.$match[1] : null;
    }

    private function ddr(string $title): ?string
    {
        return $this->find('~ddr ?([2-6])~i', $title, fn (string $generation): string => 'DDR'.$generation);
    }

    private function capacity(string $title): ?string
    {
        return $this->find('~(?<![\d.x])(?<!\d,)(\d+(?:[.,]\d{1,2})? ?[GT]B)(?![a-z/])~i', $title, function (string $size): string {
            $size = strtoupper(ltrim((string) preg_replace(['~ ?([GT]B)~i', '~\.~'], [' $1', ','], $size), '0'));

            // The same drive is sold as 1000 GB, 1024 GB and 1 TB.
            return (string) preg_replace_callback('~^([1248])0(?:00|24|48|96) GB$~', fn (array $match): string => $match[1].' TB', $size);
        });
    }

    private function find(string $pattern, string $title, callable $format): ?string
    {
        return preg_match($pattern, $title, $match) ? $format($match[1] ?? '') : null;
    }
}
