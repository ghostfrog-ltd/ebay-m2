<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Test\Unit\Model\ModelKey;

use GhostFrog\Ebay\Model\ModelKey\AppleDevices;
use GhostFrog\Ebay\Model\ModelKey\AppleMac;
use GhostFrog\Ebay\Model\ModelKey\Classifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Titles are from live eBay UK listings, 1 January 2027, unless marked as made up. */
final class CamerasTest extends TestCase
{
    #[DataProvider('cases')]
    public function testKey(string $title, string $key): void
    {
        $found = (new Classifier(new AppleMac(), new AppleDevices()))->columns('ebay-actioncams', $title, []);
        self::assertSame($key, $found['model_key']);
    }

    public static function cases(): iterable
    {
        yield ['GoPro MAX2 360 Waterproof Action Camera Touch Screen 29mp 8k Quality', 'gopro-max-2'];
        yield 'made up: two batteries, not a MAX 2' => ['GoPro MAX 2 batteries and case', 'gopro-max'];
        yield ['GOPRO MAX SPCC1 Used', 'gopro-max'];
        yield ['GoPro Mission 1 Pro (CHDHW-011) Action Camera - Brand New', 'gopro-mission-1-pro'];
        yield ['GoPro MISSION 1 camera Bargain with extras see description used 5 times at most', 'gopro-mission-1'];
        yield ['GoPro HERO 4K (2024) Action Camera Bundle + Accessories', 'gopro-hero-2024'];
        yield ['GoPro 12 Black And Loads Of extras', 'gopro-hero12'];
        yield ['GOPRO Action Camera HERO10BLACK Used', 'gopro-hero10'];
        yield ['GOPRO Wearable Camera CHDHX-121-FW Used', 'gopro-hero12'];
        yield ['GoPro 11 Black mini For Parts Only  (Faulty) Read *Description*', 'gopro-hero11-mini'];
        yield ['Go Pro Hero Black 7 Camera With Accessories And A Case', 'gopro-hero7-black'];
        yield 'two cameras' => ['Go Pro Hero Black 7 And Hero Black 5', 'unknown'];
        yield 'colour not given' => ['GO PRO Action Camera HERO7 Used', 'unknown'];
        yield ['GoPro Hero Session High-Resolution Camera Works', 'gopro-hero-session'];
        yield ['GoPro HD HERO2', 'gopro-hero2'];
        yield ['GoPro Hero+  unused ', 'gopro-hero-plus'];
        yield 'made up: a plus sign for extras' => ['GoPro Hero + charger', 'unknown'];
        yield ['Genuine GoPro Charging Cable Micro USB for Hero1 2 3 4 Session 4 ', 'unknown'];
        yield ['Apeman A80 Action Camera 4K Ultra HD GOPRO Wi-Fi Waterproof Time-Lapse', 'unknown'];
        yield ['DJI Osmo Pocket 4P Gimbal Camera - Vlog Combo - Black', 'dji-osmo-pocket-4p'];
        yield ['DJI Osmo Pocket 4 Creator Combo Action Camera - Brand New', 'dji-osmo-pocket-4'];
        yield ['DJI Action Camera Pocket2 Creator Combo Used', 'dji-pocket-2'];
        yield ['DJI Osmo Pocket Handheld Gimbal Camera 64GB Card Case Accessories Box', 'dji-osmo-pocket'];
        yield ['Scratch Protection Decals for DJI For Osmo Pocket 4P For Gimbal ABS Material', 'unknown'];
        yield ['DJI Osmo Nano Standard Combo (64GB) 4K Video Action Camera', 'dji-osmo-nano-64gb'];
        yield ['DJI Osmo Action 4K HD Camera', 'dji-osmo-action'];
        yield ['DJI Osmo Action 4 Essential Combo 4K/120fps Action Camera', 'dji-osmo-action-4'];
        yield ['DJI Osmo action 5Pro Adventure Pack.', 'dji-osmo-action-5-pro'];
        yield ['DJI Osmo Action 1.5m Extension Rod Kit professionally Refurbished Refurb', 'unknown'];
        yield ['DJI Neo, Mini Drone With 4K UHD Camera for Adults', 'unknown'];
        yield ['Insta360 X6 Essentials Bundle Black Action Camera 360° 8K 50fps Kit', 'insta360-x6'];
        yield ['For Insta360 X6 Quick Detach Magnetic Base Aluminum Alloy Mounting Accessory', 'unknown'];
        yield ['Insta360 Ace Pro 3 8K Action Camera Leica Lens AI Stabilization Black fr Outdoor', 'insta360-ace-pro-3'];
        yield ['Insta360 Luna Ultra 8K Gimbal Camera Body', 'insta360-luna-ultra'];
        yield ['Insta360 Luna Pro Standard Bundle (Cosmic Black) Camcorder - Brand New', 'insta360-luna-pro'];
        yield ['Insta360 Go3/Go 3s Magnet Pendant Safety Cord One Size', 'unknown'];
        yield ['AKASO Brave 4 Pro Action Camera with 64GB microSDXC Memory Card', 'akaso-brave-4-pro'];
        yield ['Akaso Action Camera Brave7 LE Used', 'akaso-brave-7-le'];
        yield ['Drift Ghost-S HD Action Camera 2.0in LCD MicroSD USB Bundle Accessories', 'drift-ghost-s'];
        yield ['SJCAM C110+ 4K UHD Action Camera 1.3in Screen Waterproof MicroSD USB White', 'sjcam-c110-plus'];
        yield ['SJCAM Remote Control Watch for C300 C200 SJ20 SJ11 SJ6 SJ8 SJ10 A10 A20 A50', 'unknown'];
    }
}
