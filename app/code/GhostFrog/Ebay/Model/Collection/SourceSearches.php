<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Collection;

/**
 * What each source searches for. Whether a source is collect-only (price history, with no opportunities, price
 * checks or alerts) is not set here: it is the collect_only column of ghostfrog_ebay_sources, edited in Admin.
 * A data patch that adds a source to collect only must insert collect_only = 1.
 */
final class SourceSearches
{
    /**
     * Source domains collected as research data only. On top of the collect-only exclusions, their sales never
     * become sold comparables and their listings get no Trading enrichment, condition checks or final-price
     * checks. They are tracked by the daily research snapshot instead (Model/Research).
     */
    public static function research(): array
    {
        return array_keys(array_filter(self::DEFINITIONS, static fn(array $definition): bool => !empty($definition['research'])));
    }

    /**
     * Source domains whose listings get a Trading GetItem call only when the title can be keyed. Measured on
     * 155,405 enriched listings (December 2026): for these sources GetItem keyed about 70 of 20,300 listings
     * whose title could not be keyed, so the call was wasted quota. (honda-nc750 was on the list until its
     * search was narrowed to NC700/NC750 parts, where item specifics do supply part numbers and fitment.) Such a listing is keyed "unknown" at
     * collection instead; a later key rebuild that keys it puts it back in the enrichment top-up.
     */
    public static function getItemNeedsTitleKey(): array
    {
        return array_keys(array_filter(
            self::DEFINITIONS,
            static fn(array $definition): bool => !empty($definition['getitem_needs_title_key'])
        ));
    }

    // Search seeds from the Python retrieve adapters, keyed by sources.domain.
    public const DEFINITIONS = [
        'motomine' => [
            'seller' => 'motomine',
            'page_limit' => 4,
            'listing_limit' => 250,
            'queries' => ['spares repair'],
        ],
        'ebay-motorcycles' => [
            // Every complete bike, working or spares/repair, from UK sellers other than MotoMine (its own
            // source). Keys match MotoMine's without the "motomine-" prefix, so the two line up by model.
            // Motorcycles & Scooters (422), without Trikes, ATVs & Quads (18449). On 2026-12-13 it held about
            // 440 auctions and 900 Buy It Now bikes, roughly 125 new a day. Its 35,000 classified ads are left
            // out: they never show a sold price.
            'categories' => [422],
            'exclude_leaf_categories' => [18449],
            'filters' => [
                'bin' => 'itemLocationCountry:GB,excludeSellers:{motomine}',
                'auction' => 'itemLocationCountry:GB,excludeSellers:{motomine}',
            ],
            'page_size' => 200,
            // No search words: the whole category.
            'queries' => [''],
        ],
        'ebay-apple' => [
            'categories' => [9355, 171485, 111422, 179, 15032],
            'queries' => ['apple'],
            'category_queries' => [
                111422 => [
                    'apple macbook',
                    'MacBook Pro M1 Max 64GB',
                    'MacBook Pro M2 Max 96GB',
                    'MacBook Pro M3 Max 4TB',
                    'MacBook Pro M4 Max 128GB',
                    'MacBook Pro 64GB',
                    'MacBook Pro 96GB',
                    'MacBook Pro 128GB',
                    'MacBook Pro 2TB',
                    'MacBook Pro 4TB',
                    'MacBook Pro 8TB',
                ],
                179 => [
                    'apple desktop',
                    'Mac Studio M1 Ultra',
                    'Mac Studio M2 Ultra',
                    'Mac Studio M3 Ultra',
                    'Mac Studio Max',
                    'Mac Studio Ultra',
                    'Mac Pro M2 Ultra',
                    'Mac Pro Apple Silicon',
                ],
            ],
        ],
        'ebay-ipod' => [
            // iPods & MP3 Players. Model terms keep generic MP3 players out of the results.
            'categories' => [73839],
            'queries' => [
                'ipod classic',
                'ipod video',
                'ipod nano',
                'ipod touch',
                'ipod shuffle',
                'ipod mini',
            ],
        ],
        'ebay-rc' => [
            // RC cars and kits (182183) and RC vehicle parts (182187). The toy-grade
            // "Remote-Controlled Toys" category (84912) is deliberately left out.
            'categories' => [182183, 182187],
            // A Buy It Now floor drops pocket-money cars. Auctions are left unfiltered
            // because good kits often start at 99p.
            'filters' => ['bin' => 'price:[30..],priceCurrency:GBP'],
            'category_queries' => [
                182183 => [
                    '(schumacher, xray, "team associated", losi, tlr, kyosho, yokomo, mugen)',
                    '(tekno, infinity, awesomatix, serpent, trf, tamiya)',
                    '(nitro, "1/8 buggy", "touring car", "pan car", "1/10 buggy", vintage)',
                ],
                182187 => [
                    '(sanwa, futaba, hobbywing, lrp, tekin, orion, savox)',
                    '(nitro, novarossi, picco, reds, sirio, "os engine")',
                    '(schumacher, xray, "team associated", losi, tlr, kyosho, yokomo, mugen)',
                    '(tekno, infinity, awesomatix, serpent, trf)',
                ],
            ],
        ],
        'ebay-rc-3d' => [
            // Research data on 3D-printed and aftermarket RC car parts: who sells what, and how fast.
            // Never ranked, never a sold comparable, never alerted on.
            'research' => true,
            // RC Model Vehicle Parts & Accs (182187), which leaves out toy-grade RC (84912) and complete
            // vehicles. Its body-part and electronics leaves for aircraft, boats, tanks and drones are dropped.
            'categories' => [182187],
            'exclude_leaf_categories' => [182204, 182205, 34058, 116077, 182207, 27652, 183470],
            // Every match on 2026-11-28 was Buy It Now. UK-located sellers only: the same searches return
            // about 11,000 listings worldwide, more than the daily Browse quota could snapshot.
            'sale_types' => ['bin'],
            'filters' => ['bin' => 'itemLocationCountry:GB'],
            // Each daily run re-reads every result, so listings that drop out of search are noticed. About 30
            // calls at 200 per page for roughly 1,300 listings.
            'page_size' => 200,
            'full_sweep' => true,
            // Printed parts are often one listing offered in several colours. Each such listing is kept once,
            // keyed by its listing ID, and the snapshot sums sold and available across its variations.
            'keep_variations' => true,
            'max_pages' => 5,
            'queries' => [
                '3d printed (tt02, tt-02)',
                '3d printed (tt01, tt-01)',
                '3d printed (m05, m-05, m06, m-06, m08, m-08, "m chassis")',
                '3d printed (ta07, ta-07)',
                '3d printed trf',
                '3d printed scx24',
                '3d printed scx10',
                '3d printed scx6',
                '3d printed (trx4, trx-4)',
                '3d printed (trx4m, trx-4m)',
                '3d printed slash',
                '3d printed maxx',
                '3d printed (kraton, typhon, granite)',
                '3d printed (fcx24, fcx18)',
                '3d printed (mini-z, miniz)',
                '3d printed (144001, 124019)',
                '3d printed hyper go',
                '3d printed enduro',
                '3d printed gen8',
                '3d printed rc',
                '3d printed crawler',
                'rc crawler accessories',
                'rc scale accessories',
                'rc body mounts',
                'rc battery tray',
                'rc light buckets',
            ],
        ],
        'ebay-consoles' => [
            // Consoles (139971) only. Browse matches q against title words, so the old 'a' seed
            // only returned titles containing "A". Accessories (54968) are left out because none
            // of them classify to a model key. Each query is one 50-result page per sale type, so
            // the terms are split by console family to keep each page dense. They cover the
            // families the Consoles rules can key.
            // Games (139973) were dropped on 2026-12-02: valued with console postage and profit
            // they never became deals, yet cost a Trading call each. Switch games have their own
            // source, ebay-switch-games, with game-sized settings.
            'categories' => [139971],
            'queries' => [
                '(ps5, "playstation 5")',
                '(ps4, "playstation 4")',
                '(ps3, "playstation 3", "ps vita", "playstation vita")',
                '"xbox series"',
                '("xbox one", "xbox 360")',
                '("switch oled", "switch lite", "switch 2")',
                '"nintendo switch"',
            ],
        ],
        'ebay-switch-games' => [
            // Switch and Switch 2 games (139973), moved out of ebay-consoles so games are valued with
            // their own postage and minimum profit. Same query as before, so it adds no Browse calls.
            'categories' => [139973],
            'queries' => ['(switch, "switch 2")'],
        ],
        'ebay-stick-drift' => [
            // Controllers with stick drift, bought to repair. Controllers & Attachments (117042) only.
            // Titles saying "drift" are mostly faulty pads; "anti-drift" upgrades are graded as working.
            'categories' => [117042],
            'queries' => ['(drift, drifting)'],
        ],
        'ebay-pedals' => [
            // Guitar effects pedals, tracked model by model (Rules/Pedals).
            // Effects Pedals (181222, from the Taxonomy API), without its Boards & Cases (41412) and
            // Power Supplies (101975) leaves. UK sellers only, so postage matches the source setting.
            'categories' => [181222],
            'exclude_leaf_categories' => [41412, 101975],
            'filters' => ['bin' => 'itemLocationCountry:GB', 'auction' => 'itemLocationCountry:GB'],
            'queries' => [
                '(ds-1, sd-1, bd-2, od-3, mt-2, ds-1w, sd-1w, bd-2w)',
                '(dd-3, dd-7, dd-8, dd-200, dm-2w, ch-1, rv-6, tu-3)',
                '(rc-1, rc-3, rc-5)',
                '("big muff", "soul food", "holy grail", pog2, "pog 2", canyon, "memory man")',
                '("phase 90", "carbon copy", "dyna comp", "distortion plus", m104, m234, ts9, ts808)',
                '("hall of fame", flashback, polytune, "el capistan", flint, deco, bigsky, "big sky", timeline)',
                '(ocd, "ep booster", "morning glory", whammy, dl4, "hx stomp")',
            ],
        ],
        'ebay-vr' => [
            // VR headsets, their controllers and official parts (Rules/Vr).
            // All of Virtual Reality (183067, from the Taxonomy API), without Smartphone VR Headsets (183069) and
            // Cases, Covers & Skins (183070). On 2026-12-25 it held about 200 UK auctions and 5,500 Buy It Now
            // listings, so one search of 200 results per sale type covers it. The Buy It Now floor drops cheap new
            // straps, face covers and grips. Auctions have none, because headsets often start at 99p.
            'categories' => [183067],
            'exclude_leaf_categories' => [183069, 183070],
            // FPV goggles are listed here too. They belong to ebay-fpv, and a listing has only one source.
            'exclude_titles' => '~\b(?:fpv|dji goggles?)\b~i',
            'filters' => [
                'bin' => 'itemLocationCountry:GB,price:[15..],priceCurrency:GBP',
                'auction' => 'itemLocationCountry:GB',
            ],
            'page_size' => 200,
            // No search words: the whole category.
            'queries' => [''],
        ],
        'ebay-fpv' => [
            // FPV drones and everything they are built and flown with (Rules/Fpv): controllers, goggles, cameras,
            // video transmitters, flight controllers, ESCs, motors, receivers, batteries, frames and the rest.
            // Radio Control & RC Toys (2562) and Cameras & Photography (625), because sellers use both. "FPV" alone
            // is mostly WiFi toys, so those words are left out and the searches name the makers and parts instead.
            // On 2027-01-01 these held about 5,000 Buy It Now listings and 130 auctions, roughly 60 new a day, so
            // one page of 200 per search covers a run, at about 120 Browse calls a day.
            'categories' => [2562, 625],
            // Under £5 is mostly screws, lanyards and single propellers. Auctions have no floor.
            'filters' => [
                'bin' => 'itemLocationCountry:GB,price:[5..],priceCurrency:GBP',
                'auction' => 'itemLocationCountry:GB',
            ],
            'page_size' => 200,
            'category_queries' => [
                2562 => [
                    'fpv -wifi -foldable',
                    '(cinewhoop, whoop, tinywhoop, mobula, meteor65, meteor75, nazgul, geprc, iflight, betafpv, '
                        . 'happymodel, flywoo, diatone, darwinfpv, emax)',
                    '(radiomaster, frsky, taranis, tx16s, "jumper t", elrs, expresslrs, crossfire, "fs-i6x", '
                        . '"tbs tango", "tbs mambo")',
                    '("flight controller", betaflight, speedybee, matek, mamba, f405, f722, h743, "4in1 esc", '
                        . '"4-in-1 esc", "blheli_s", blheli, pixhawk)',
                    '(vtx, runcam, caddx, foxeer, walksnail, hdzero, "air unit", "fat shark", fatshark, skyzone, '
                        . 'eachine, rapidfire, "video transmitter")',
                    '(tmotor, 2207, 2306, 2806, 1404, xing, gemfan, hqprop, "hq prop", dalprop, "racing drone")',
                    '(tattu, cnhl, gnb, gaoneng, ovonic) (lipo, lihv, battery, batteries)',
                ],
                625 => [
                    'fpv -wifi -foldable',
                    '(avata, "dji fpv", "dji goggles", "air unit", "motion controller", "goggles 3", "goggles 2", '
                        . '"goggles n3", "goggles v2")',
                    '(cinewhoop, whoop, geprc, iflight, betafpv, happymodel, runcam, caddx, foxeer, walksnail, '
                        . 'hdzero, fatshark, "fat shark", skyzone, radiomaster, eachine)',
                ],
            ],
        ],
        'ebay-retro-pc' => [
            'getitem_needs_title_key' => true,
            'categories' => [
                11189,
                27386,
                44980,
                51197,
                164,
                170083,
                165,
            ],
            'queries' => ['a'],
        ],
        'ebay-actioncams' => [
            'getitem_needs_title_key' => true,
            // FPV drones belong to ebay-fpv. A GoPro sold for one is still a GoPro.
            'exclude_titles' => '~^(?!.*\bgopro\b).*\b(?:fpv|avata)\b~i',
            // Camcorders (11724). The old 'a' seed only matched titles containing "A": 18 of 661 listings in a
            // month were a known camera. Camera Drones (179697) was dropped: it held no action camera auctions.
            'categories' => [11724],
            'queries' => [
                '(gopro, "go pro")',
                '(dji, osmo) (action, pocket, 360)',
                '(insta360, "insta 360")',
                '(akaso, sjcam, "drift ghost")',
            ],
        ],
        'ebay-watches' => [
            'categories' => [31387],
            'queries' => ['a'],
        ],
        'ebay-tools' => [
            'categories' => [3247],
            'queries' => ['a'],
        ],
        'ebay-motors' => [
            'getitem_needs_title_key' => true,
            'categories' => [9801, 179981, '9801x'],
            'queries' => ['a'],
        ],
        'ebay-lego' => [
            'getitem_needs_title_key' => true,
            'categories' => [19006, 19001, 16722, 313],
            'queries' => ['a'],
        ],
        'ebay-pokemon' => [
            'categories' => [2611, 183454, 183454, 183448],
            'queries' => ['a'],
        ],
        'ebay-samsung' => [
            // Mobile phones (9355) covers every brand, and the old 'a' seed only matched
            // titles containing "A", which skewed results to budget Galaxy A phones and other
            // brands. Model terms keep the pages on Samsung, led by the higher-value S, Z
            // and recent mid-range A models.
            'categories' => [9355],
            'queries' => [
                '("galaxy s26", "galaxy s25")',
                '("galaxy s24", "galaxy s23", "galaxy s22")',
                '("galaxy s21", "galaxy s20", "galaxy note")',
                '("z fold", "galaxy fold")',
                '("z flip", "galaxy flip")',
                '("galaxy a57", "galaxy a56", "galaxy a55", "galaxy a36", "galaxy a35")',
            ],
        ],
        'ebay-headphones' => [
            'categories' => [112529],
            'queries' => ['a'],
        ],
        'ebay-honda-nc750' => [
            // The old 'a' seed returned every motorcycle part in the category: 125 of 5,756 listings fitted
            // an NC700 or NC750. The model terms keep the pages on parts for this bike family.
            'categories' => [179753],
            'queries' => ['(nc750, nc750x, nc750s, nc750d, nc700, nc700x, nc700s, "nc 750", "nc 700")'],
        ],
        'ebay-honda-msx125' => [
            'categories' => [179753],
            'queries' => ['honda msx 125 grom'],
        ],
        'ebay-mini-cooper' => [
            'categories' => [9801, 6030],
            'queries' => ['mini cooper'],
        ],
        'ebay-graphics-cards' => [
            'getitem_needs_title_key' => true,
            'categories' => [27386],
            'queries' => [
                'rtx 4070',
                'rtx 4070 ti',
                'rtx 4070 ti super',
                'rtx 4080',
                'rtx 4090',
                'rtx 3080',
                'rx 7800 xt',
                'rx 7900 xt',
                'rx 7900 xtx',
                'intel arc b580',
                'quadro rtx 4000',
                'quadro rtx 5000',
                'quadro rtx 6000',
                'quadro rtx 8000',
                'rtx a2000',
                'rtx a4000',
                'rtx a4500',
                'rtx a5000',
                'rtx a6000',
                'rtx 4000 ada',
                'rtx 4500 ada',
                'rtx 5000 ada',
                'rtx 6000 ada',
                'radeon pro w5700',
                'radeon pro w6800',
                'radeon pro w7500',
                'radeon pro w7600',
                'radeon pro w7800',
                'radeon pro w7900',
            ],
        ],
        'ebay-cpus' => [
            'categories' => [164],
            'queries' => [
                'ryzen 5 7600x',
                'ryzen 7 7700x',
                'ryzen 7 7800x3d',
                'ryzen 9 7900x',
                'ryzen 9 7950x',
                'intel i5 14600k',
                'intel i7 14700k',
                'intel i7 14700kf',
                'intel i9 14900k',
                'intel i9 14900kf',
            ],
        ],
        'ebay-motherboards' => [
            'categories' => [null],
            'queries' => [
                'b650 motherboard',
                'b650e motherboard',
                'x670e motherboard',
                'z790 motherboard',
                'z890 motherboard',
                'b760 motherboard',
                'asus rog strix b650e',
                'msi b650 tomahawk',
                'gigabyte b650 aorus',
                'asrock b650 motherboard',
            ],
        ],
        'ebay-camera-lenses' => [
            'categories' => [3323],
            'queries' => [
                'Sony 70-200 GM II',
                'Sony FE 85mm 1.4 GM',
                'Canon RF 85mm F1.2 L',
                'Canon RF 70-200 F2.8 L',
                'Nikon Z 70-200 F2.8 S',
                'Fujifilm GF 110mm F2',
                'Fujifilm XF 50-140 F2.8',
                'Leica Summicron M 35mm',
                'Hasselblad XCD 80mm',
                'Sigma 85mm F1.4 DG DN Art',
                'Tamron 35-150 F2-2.8 Sony',
                'Tamron 70-180 F2.8 Sony',
            ],
        ],
        'ebay-industrial-automation' => [
            'getitem_needs_title_key' => true,
            'categories' => [null],
            'queries' => [
                'Siemens SIMATIC PLC',
                'Siemens S7-1500 CPU',
                'Siemens HMI panel',
                'Allen Bradley PLC',
                'Allen Bradley PanelView',
                'Omron PLC CPU',
                'Mitsubishi servo drive',
                'Pilz safety controller',
                'Beckhoff PLC',
                'B&R industrial PC',
                'Control Techniques drive',
                'Schneider Electric PLC',
            ],
        ],
    ];
}
