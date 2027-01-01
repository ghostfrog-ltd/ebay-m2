<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Test\Unit\Model\ModelKey;

use GhostFrog\Ebay\Model\Collection\SourceSearches;
use GhostFrog\Ebay\Model\ModelKey\AppleDevices;
use GhostFrog\Ebay\Model\ModelKey\AppleMac;
use GhostFrog\Ebay\Model\ModelKey\Classifier;
use GhostFrog\Ebay\Model\ModelKey\Rules\Fpv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Titles are from live eBay UK listings, 1 January 2027. */
final class FpvTest extends TestCase
{
    #[DataProvider('cases')]
    public function testTypeAndKey(string $title, string $type, string $key = 'unknown'): void
    {
        $found = (new Classifier(new AppleMac(), new AppleDevices()))->columns(Fpv::SOURCE, $title, []);
        self::assertSame([$type, $key], [$found['item_type'], $found['model_key']]);
        self::assertArrayHasKey($type, Fpv::TYPES);
    }

    public function testFpvListingsAreLeftToTheFpvSource(): void
    {
        $vr = SourceSearches::DEFINITIONS['ebay-vr']['exclude_titles'];
        self::assertSame(1, preg_match($vr, 'DJI Goggles N3 FPV Headset - Brand New And Unopened'));
        self::assertSame(0, preg_match($vr, 'Meta Quest 3 512GB VR Headset + 2 Controllers'));
        $cams = SourceSearches::DEFINITIONS['ebay-actioncams']['exclude_titles'];
        self::assertSame(1, preg_match($cams, 'DJI Avata 2 Fly More Combo'));
        self::assertSame(0, preg_match($cams, 'GEPRC Naked GoPro Hero 11 FPV Camera'));
    }

    public static function cases(): iterable
    {
        yield ['DJI Avata 2 FPV Drone Only - Mint Condition (Unbound)', 'fpv-drone', 'fpv-drone-dji-avata-2-drone-only'];
        yield ['DJI Avata 2 Ready to Fly FPV Drone Bundle with Goggles & Controller', 'fpv-drone', 'fpv-drone-dji-avata-2-combo'];
        yield ['DJI Avata 2 Fly More Combo - UNBOUND - Great Condition', 'fpv-drone', 'fpv-drone-dji-avata-2-fly-more-combo'];
        yield ['DJI Avata 360 Drone', 'fpv-drone', 'fpv-drone-dji-avata-360-contents-unstated'];
        yield ['DJI FPV Combo (UK) - inc. ND Filters', 'fpv-drone', 'fpv-drone-dji-fpv-combo'];
        yield ['BETAFPV Meteor75 Pro II O4 Wide ELRS FPV Drone + 4 Batteries', 'fpv-drone', 'fpv-drone-betafpv-meteor75-pro-ii-o4'];
        yield ['BETAFPV Pavo20 Pro II 3S PNP ELRS 2.4G Cinewhoop No DJI O4 Air Unit No Battery', 'fpv-drone', 'fpv-drone-betafpv-pavo20-pro-ii-no-video'];
        yield ['GEPRC Mark4 8" Quadcopter Drone Frame', 'fpv-frame'];
        yield ['Genuine iFlight Nazgul F5 Yellow 5 Inch FPV Propellers New Pack', 'fpv-props'];
        yield ['BETAFPV Air75 II Racing Whoop | Defective, USB Video Fault', 'fpv-drone'];
        yield ['FrSky Taranis X9D Plus (UK/EU-LBT) Transmitter  X8R Receiver & Aluminium Case', 'fpv-radio', 'fpv-radio-frsky-x9d-plus'];
        yield ['RadioMaster GX12 2.4GHz Gemini ELRS Transmitter LCD Screen w/ Case Blue', 'fpv-radio', 'fpv-radio-radiomaster-gx12-elrs'];
        yield ['Flysky FS-i6X 2.4GHz ', 'fpv-radio', 'fpv-radio-flysky-fs-i6x'];
        yield ['RadioMaster TX12 MKII Radio Transmitter Carry Case - Never Used', 'fpv-extra'];
        yield ['FrSky Taranis Q X7 2.4GHz ACCST Console RC Transmitter Battery Cover Only', 'fpv-extra'];
        yield ['Dji Fpv Drone Vision Sensor Positioning Module *Fast Free Shipping* *Tested* (Z)', 'fpv-extra'];
        yield ['1.2M DJI FPV GOGGLES V2 XT60 POWER CHARGING CABLE - CONNECT XT60 BATTERY - UK', 'fpv-extra'];
        yield ['RUSH TANK MAX SOLO 2.5W VTX 48CH FPV Video Transmitter CNC Shell', 'fpv-video', 'fpv-video-rush-tank-max-solo'];
        yield ['DJI RC Motion 3 Controller for Avata 2 & Neo – Unused – Genuine DJI', 'fpv-radio', 'fpv-radio-dji-rc-motion-3'];
        yield ['DJI Goggles N3 , perfect Working Condition', 'fpv-goggles', 'fpv-goggles-dji-goggles-n3'];
        yield ['Skyzone Cobra X V4 FPV Goggles 5.8GHz Receiver with Dual Antennas', 'fpv-goggles', 'fpv-goggles-skyzone-cobra-x-v4'];
        yield ['FPV Camera Runcam Phoenix 2 SP V3 4:3/16:9 Night View 5-36V Racing Drones', 'fpv-camera', 'fpv-camera-runcam-phoenix-2-sp-v3'];
        yield ['DJI O3 Air Unit FPV Digital Camera new', 'fpv-video', 'fpv-video-dji-o3'];
        yield ['BetaFPV - Dji O4 Pro Air Unit ND 16 Filter For Pavo20 Pro', 'fpv-extra'];
        yield ['SpeedyBee F7 V3 Flight Controller 500MB Flash 3S-6S Lipo for FPV Freestyle Drone', 'fpv-board', 'fpv-board-speedybee-f7-v3'];
        yield ['F405 Mamba Stack (F4 Flight Controller, 40A x 4 ESC)', 'fpv-board', 'fpv-board-mamba-f405-stack'];
        yield ['Emax Eco II(2) 2207 1700kv FPV drone motors 6S (set of 4)', 'fpv-motor', 'fpv-motor-emax-2207-1700kv-x4'];
        yield ['4PCS XING E 2207 Brushless Motor FPV RC Multicopter Racing Drone 6S KV 1800 2450', 'fpv-motor'];
        yield ['RadioMaster RP3 ELRS Receiver', 'fpv-receiver', 'fpv-receiver-radiomaster-rp3'];
        yield ['3x Tattu 450mAh 2S 7.6V 95C LiHV XT30 FPV Batteries', 'fpv-battery', 'fpv-battery-tattu-450mah-2s-x3'];
        yield ['FPV Drone Starter Bundle – HDZero BoxPro, Meteor75 Pro, RadioMaster+Accessories', 'fpv-bundle'];
        yield ['Foldable 8K Camera Drone With WiFi FPV And Obstacle Avoidance Plus Remote', 'fpv-toy'];
    }
}
