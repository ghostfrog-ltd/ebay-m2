<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Test\Unit\Model\Research;

use GhostFrog\Ebay\Model\Research\RcPrintParser;
use GhostFrog\Ebay\Model\Research\Store;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RcPrintParserTest extends TestCase
{
    #[DataProvider('titles')]
    public function testReadsChassisAndPartType(string $title, string $chassis, string $part): void
    {
        self::assertSame($chassis, RcPrintParser::chassis($title), $title);
        self::assertSame($part, RcPrintParser::partType($title), $title);
    }

    public static function titles(): array
    {
        return [
            ['3D Printed Tamiya TT-02 Battery Tray Holder', 'tamiya-tt02', 'battery_tray'],
            ['TT02 magnetic body mounts 3d printed', 'tamiya-tt02', 'body_mount'],
            ['Tamiya TT01 TT-01E gear cover 3D printed', 'tamiya-tt01', 'gear_cover'],
            ['M-05 M05 front bumper 3d printed tamiya', 'tamiya-m05', 'bumper'],
            ['Tamiya M chassis interior M-08 3D printed', 'tamiya-m-chassis', 'interior'],
            ['M3 M5 M8 screw set for RC car', RcPrintParser::OTHER, RcPrintParser::OTHER],
            ['Tamiya TA07 Pro chassis brace', 'tamiya-ta07', 'brace'],
            ['Axial SCX24 Jeep light buckets 3D printed', 'axial-scx24', 'light_bucket'],
            ['SCX24 / FCX24 servo mount 3d printed', 'axial-scx24', 'servo_mount'],
            ['FCX24 and SCX24 servo mount', 'fms-fcx24', 'servo_mount'],
            ['SCX10 III scale jerry can 3d printed', 'axial-scx10', 'scale_accessory'],
            ['Axial SCX6 roof rack', 'axial-scx6', 'scale_accessory'],
            ['Traxxas TRX4M Defender interior 3D printed', 'traxxas-trx4m', 'interior'],
            ['TRX-4M bronco battery tray', 'traxxas-trx4m', 'battery_tray'],
            ['Traxxas TRX-4 Sport headlight bucket', 'traxxas-trx4', 'light_bucket'],
            ['Traxxas Slash 2wd front bumper', 'traxxas-slash', 'bumper'],
            ['Traxxas X-Maxx body mount 3d printed', 'traxxas-xmaxx', 'body_mount'],
            ['Traxxas Maxx 4S chassis brace', 'traxxas-maxx', 'brace'],
            ['Arrma Kraton 6S body post', 'arrma-kraton', 'body_mount'],
            ['Arrma Granite 4x4 battery strap', 'arrma-granite', 'battery_tray'],
            ['FMS FCX18 LC80 interior', 'fms-fcx18', 'interior'],
            ['Kyosho Mini-Z body holder 3D printed', 'kyosho-mini-z', 'body_mount'],
            ['WLtoys 144001 servo bracket 3d printed', 'wltoys-144001', 'servo_mount'],
            ['MJX Hyper Go 16208 bumper', 'mjx-hyper-go', 'bumper'],
            ['Element Enduro Trailrunner cockpit', 'element-enduro', 'interior'],
            ['Redcat Gen8 Scout II sliders rock sliders', 'redcat-gen8', 'scale_accessory'],
            ['3D printed RC crawler accessories pack', RcPrintParser::OTHER, 'scale_accessory'],
            ['3d printed rc part', RcPrintParser::OTHER, RcPrintParser::OTHER],
        ];
    }

    public function testDetailsNormaliseSearchEvidence(): void
    {
        $details = Store::details('SCX24 battery tray', [
            'seller' => ' printshop ',
            'country' => 'gb',
            'city' => 'Leeds',
            'started' => '2026-11-06T19:39:38.000Z',
        ]);
        self::assertSame([
            'seller' => 'printshop',
            'ships_from_country' => 'GB',
            'ships_from_city' => 'Leeds',
            'listing_started_at' => '2026-11-06 19:39:38',
            'chassis' => 'axial-scx24',
            'part_type' => 'battery_tray',
        ], $details);
        self::assertNull(Store::details('', ['country' => 'Great Britain'])['ships_from_country']);
    }
}
