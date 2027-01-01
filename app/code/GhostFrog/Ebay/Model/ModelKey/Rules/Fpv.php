<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\ModelKey\Rules;

/**
 * FPV drones and everything they are built and flown with: controllers, goggles, cameras, video transmitters,
 * boards, motors, receivers, batteries and the rest.
 *
 * Every listing gets a type, so the parts can be filtered even when the exact model is not known. Named models
 * also get a key, such as "fpv-drone-dji-avata-2-drone-only", "fpv-radio-radiomaster-pocket-elrs" or
 * "fpv-board-speedybee-f405-v4-stack". The words that change the price are part of the key: what comes with a DJI
 * drone, the video system of a ready-built quad, the radio link of a controller, and how many motors or batteries
 * are in the pack. Mixed bundles, mounts, cases, prints and unbranded parts stay unknown.
 */
final class Fpv
{
    public const SOURCE = 'ebay-fpv';

    public const TYPES = [
        'fpv-drone' => 'FPV: Drone',
        'fpv-radio' => 'FPV: Controller',
        'fpv-goggles' => 'FPV: Goggles',
        'fpv-camera' => 'FPV: Camera',
        'fpv-video' => 'FPV: Video transmitter or air unit',
        'fpv-board' => 'FPV: Circuit board (flight controller, ESC)',
        'fpv-motor' => 'FPV: Motor',
        'fpv-receiver' => 'FPV: Receiver or radio module',
        'fpv-battery' => 'FPV: Battery or charger',
        'fpv-frame' => 'FPV: Frame',
        'fpv-props' => 'FPV: Propellers',
        'fpv-antenna' => 'FPV: Antenna',
        'fpv-extra' => 'FPV: Case, mount, cable or spare',
        'fpv-other' => 'FPV: Other',
        'fpv-bundle' => 'FPV: Mixed bundle',
        'fpv-toy' => 'FPV: Toy or not FPV',
    ];

    /** DJI models: each is sold alone or as a kit, at very different prices. */
    private const DJI = [
        'dji-avata-360' => '\bavata ?360\b',
        'dji-avata-2' => '\bavata ?2\b',
        'dji-avata-1' => '\bavata(?: 1)?\b',
        'dji-fpv' => '\bdji fpv\b(?! ?(?:goggles|remote|controller|motion|air unit|system|camera))',
    ];

    /** Ready-built quads. The longer name goes first. */
    private const DRONES = [
        'betafpv-meteor75-pro-ii' => '\bmeteor ?75 ?pro ?(?:ii|2)\b',
        'betafpv-meteor75-pro' => '\bmeteor ?75 ?pro\b',
        'betafpv-meteor75' => '\bmeteor ?75\b',
        'betafpv-meteor85' => '\bmeteor ?85\b',
        'betafpv-meteor65-pro' => '\bmeteor ?65 ?pro\b',
        'betafpv-meteor65' => '\bmeteor ?65\b',
        'betafpv-air65-ii' => '\bair ?65 ?(?:ii|2)\b',
        'betafpv-air65' => '\bair ?65\b',
        'betafpv-air75-ii' => '\bair ?75 ?(?:ii|2)\b',
        'betafpv-air75' => '\bair ?75\b',
        'betafpv-pavo20-pro-ii' => '\bpavo ?20 ?pro ?(?:ii|2)\b',
        'betafpv-pavo20-pro' => '\bpavo ?20 ?pro\b',
        'betafpv-pavo20' => '\bpavo ?20\b',
        'betafpv-pavo25' => '\bpavo ?25\b',
        'betafpv-pavo35' => '\bpavo ?35\b',
        'betafpv-pavo-pico-ii' => '\bpavo ?pico ?(?:ii|i\||2)(?!\w)',
        'betafpv-pavo-pico' => '\bpavo ?pico\b',
        'betafpv-cetus-x' => '\bcetus ?x\b',
        'betafpv-cetus-pro' => '\bcetus ?pro\b',
        'betafpv-cetus' => '\bcetus\b',
        'betafpv-aquila16' => '\baquila ?16\b',
        'betafpv-aquila20' => '\baquila ?20\b',
        'geprc-cinelog20' => '\bcinelog ?20\b',
        'geprc-cinelog25-v2' => '\bcinelog ?25 ?v2\b',
        'geprc-cinelog25' => '\bcinelog ?25\b',
        'geprc-cinelog30-v3' => '\bcinelog ?30 ?v3\b',
        'geprc-cinelog30' => '\bcinelog ?30\b',
        'geprc-cinelog35-v3' => '\bcinelog ?35 ?v3\b',
        'geprc-cinelog35-v2' => '\bcinelog ?35 ?v2\b',
        'geprc-cinelog35' => '\bcinelog ?35\b',
        'geprc-cinebot30' => '\bcinebot ?30\b',
        'geprc-darkstar16' => '\bdarkstar ?16\b',
        'geprc-darkstar20' => '\bdarkstar ?20\b',
        'geprc-vapor-d5' => '\bvapor[ -]?d5\b',
        'geprc-vapor-d6' => '\bvapor[ -]?d6\b',
        'geprc-vapor-x5' => '\bvapor[ -]?x5\b',
        'geprc-vapor-x6' => '\bvapor[ -]?x6\b',
        'geprc-mark5' => '\b(?:geprc|gep) ?mark ?5\b',
        'geprc-mark4' => '\b(?:geprc|gep) ?mark ?4\b',
        'geprc-crocodile75' => '\bcrocodile ?75\b',
        'iflight-nazgul-evoque-f5' => '\bevoque ?f5\w?\b',
        'iflight-nazgul-evoque-f6' => '\bevoque ?f6\w?\b',
        'iflight-nazgul-eco' => '\bnazgul\b.*\beco\b',
        'iflight-nazgul5' => '\bnazgul ?(?:5|f5|xl5)\b',
        'iflight-chimera7-pro' => '\bchimera ?7 ?pro\b',
        'iflight-chimera7' => '\bchimera ?7\b',
        'iflight-chimera4' => '\bchimera ?4\b',
        'iflight-protek25' => '\bprotek ?25\b',
        'iflight-protek35' => '\bprotek ?35\b',
        'iflight-defender20' => '\bdefender ?20\b',
        'iflight-defender25' => '\bdefender ?25\b',
        'iflight-defender16' => '\bdefender ?16\b',
        'iflight-afterburner' => '\bafterburner\b',
        'happymodel-mobula6' => '\bmobula ?6\b',
        'happymodel-mobula7' => '\bmobula ?7\b',
        'happymodel-mobula8' => '\bmobula ?8\b',
        'happymodel-crux35' => '\bcrux ?35\b',
        'happymodel-crux3' => '\bcrux ?3\b',
        'emax-tinyhawk-3' => '\btiny ?hawk ?(?:3|iii)\b',
        'emax-tinyhawk-2' => '\btiny ?hawk ?(?:2|ii)\b',
        'emax-tinyhawk-freestyle' => '\btiny ?hawk ?freestyle\b',
        'emax-tinyhawk' => '\btiny ?hawk\b',
        'emax-babyhawk' => '\bbaby ?hawk\b',
        'eachine-wizard-x220' => '\bwizard ?x220\w?\b',
        'darwinfpv-babyape' => '\bbaby ?ape\b',
        'darwinfpv-cineape' => '\bcine ?ape ?\d*\b',
        'speedybee-bee25' => '\bbee ?25\b',
        'speedybee-bee35' => '\bbee ?35\b',
        'speedybee-master5' => '\bmaster ?5\b',
        'furibee-x215-pro' => '\bx215 ?pro\b',
    ];

    private const RADIOS = [
        'radiomaster-tx16s-mk3' => '\btx16s\b.*\b(?:mk ?(?:iii|3)|mark ?(?:iii|3))\b',
        'radiomaster-tx16s-max' => '\btx16s\b.*\bmax\b',
        'radiomaster-tx16s-mk2' => '\btx16s ?(?:mk ?(?:ii|2)|mark ?(?:ii|2))\b',
        'radiomaster-tx16s' => '\btx16s\b',
        'radiomaster-tx15-max' => '\btx15\b.*\bmax\b',
        'radiomaster-tx15' => '\btx15\b',
        'radiomaster-tx12-mk2' => '\btx12 ?(?:mk ?(?:ii|2)|mark ?(?:ii|2))\b',
        'radiomaster-tx12' => '\btx12\b',
        'radiomaster-gx12' => '\bgx12\b',
        'radiomaster-boxer-max' => '\bboxer\b.*\bmax\b',
        'radiomaster-boxer-crush' => '\bboxer\b.*\bcrush\b',
        'radiomaster-boxer' => '\bradio ?master\b.*\bboxer\b|\bboxer\b.*\b(?:elrs|expresslrs|4in1)\b',
        'radiomaster-zorro' => '\bradio ?master\b.*\bzorro\b',
        'radiomaster-pocket-crush' => '\bradio ?master\b.*\bpocket\b.*\bcrush\b',
        'radiomaster-pocket' => '\bradio ?master\b.*\bpocket\b',
        'radiomaster-t8l' => '\bt8l\b',
        'radiomaster-mt12' => '\bmt12\b',
        'jumper-t20s' => '\bjumper\b.*\bt20 ?s\b',
        'jumper-t20' => '\bjumper\b.*\bt20\b',
        'jumper-t16' => '\bjumper\b.*\bt16\b',
        'jumper-t15' => '\bjumper\b.*\bt15\b',
        'jumper-t14' => '\bjumper\b.*\bt14\b',
        'jumper-t12' => '\bjumper\b.*\bt12\b',
        'jumper-t-pro' => '\bjumper\b.*\bt[- ]?pro\b',
        'jumper-t-lite-v2' => '\bjumper\b.*\bt[- ]?lite (?:v ?)?2\b',
        'jumper-t-lite' => '\bjumper\b.*\bt[- ]?lite\b',
        'jumper-bumblebee' => '\bjumper\b.*\bbumblebee\b',
        'frsky-x9d-plus-2019' => '\bx9d\b.*\b2019\b|\b2019\b.*\bx9d\b',
        'frsky-x9d-plus-se' => '\bx9d\b.*\b(?:se|special edition)\b',
        'frsky-x9d-plus' => '\bx9d ?(?:\+|plus)|\bplus x9d\b',
        'frsky-x9d' => '\bx9d\b',
        'frsky-x9e' => '\bx9e\b',
        'frsky-x9-lite-s' => '\bx9 ?lite ?s\b',
        'frsky-x9-lite' => '\bx9 ?lite\b',
        'frsky-x-lite-pro' => '\bx-?lite ?pro\b',
        'frsky-x-lite' => '\btaranis x-?lite\b|\bfrsky x-?lite\b',
        'frsky-qx7s' => '\bq ?x7s\b',
        'frsky-qx7' => '\bq ?x ?7\b|\btaranis q7\b',
        'frsky-x10s-express' => '\bx10s? express\b',
        'frsky-x10s' => '\bx10s\b',
        'frsky-x10' => '\bhorus x10\b',
        'frsky-x12s' => '\bx12s\b',
        'frsky-x14s' => '\bx14s\b',
        'frsky-x14' => '\bx14\b',
        'frsky-x18s' => '\bx18s\b',
        'frsky-x18' => '\bx18\b',
        'frsky-x20-pro' => '\bx20 ?pro\b',
        'frsky-x20r' => '\bx20r\b',
        'frsky-x20s' => '\bx20s\b',
        'frsky-x20' => '\bx20\b',
        'tbs-tango-2-pro' => '\btango ?(?:2|ii) ?pro\b',
        'tbs-tango-2' => '\btango ?(?:2|ii)\b',
        'tbs-mambo' => '\btbs\b.*\bmambo\b',
        'betafpv-literadio-2-se' => '\blite ?radio ?2 ?se\b',
        'betafpv-literadio-3-pro' => '\blite ?radio ?3 ?pro\b',
        'betafpv-literadio-3' => '\blite ?radio ?3\b',
        'betafpv-literadio-2' => '\blite ?radio ?2\b',
        'flysky-fs-i6x' => '\bi6x\b',
        'flysky-fs-i6s' => '\bfs-?i6s\b',
        'flysky-fs-i6' => '\bfs-?i6\b',
        'flysky-pl18' => '\bpl18\w*\b',
        'flysky-el18' => '\bel18\b',
        'dji-rc-motion-3' => '\b(?:rc ?)?motion(?: controller)? 3\b',
        'dji-rc-motion-2' => '\b(?:rc ?)?motion(?: controller)? 2\b',
        'dji-fpv-remote-3' => '\bdji\b.*\b(?:remote|controller)\b(?: controller)? 3\b(?!.*\bmotion\b)|\bdji\b.*\bfpv (?:remote )?controller 3\b',
        'dji-fpv-remote-2' => '\bdji\b.*\bfpv (?:remote )?controller 2\b',
        'dji-fpv-remote-1' => '\bdji\b.*\bfpv (?:remote )?controller 1\b',
        'dji-motion-controller-1' => '\bfc7bmc\b|\bdji\b.*\bmotion controller\b',
    ];

    private const GOGGLES = [
        'dji-goggles-n3' => '\bgoggles? ?n3\b',
        'dji-goggles-3' => '\bdji\b.*\bgoggles? 3\b|\bgoggles? 3\b.*\b(?:dji|avata)\b',
        'dji-goggles-integra' => '\bgoggles? ?integra\b',
        'dji-goggles-2' => '\bdji\b.*\bgoggles? 2\b|\bgoggles? 2\b.*\b(?:dji|avata)\b',
        'dji-fpv-goggles-v2' => '\bgoggles? ?v2\b.*\bdji\b|\bdji\b.*\bgoggles? ?v2\b',
        'dji-goggles-racing-edition' => '\bdji\b.*\bgoggles?\b.*\b(?:racing edition|\bre\b)',
        'dji-goggles-white' => '\bdji\b.*\bgoggles?\b.*\b(?:white|g1s|mavic)\b|\bg1s\b.*\bdji\b',
        'hdzero-boxpro-plus' => '\bbox ?pro ?(?:\+|plus)',
        'hdzero-boxpro' => '\bbox ?pro\b',
        'hdzero-goggle-2' => '\bhd ?zero\b.*\bgoggles? 2\b',
        'hdzero-goggle' => '\bhd ?zero\b.*\bgoggles?\b(?! ?\d)',
        'walksnail-goggles-x' => '\bgoggles? x\b',
        'walksnail-goggles-l' => '\bgoggles? l\b',
        'fatshark-hdo3' => '\bhdo ?3\b',
        'fatshark-hdo2' => '\bhdo ?2\b',
        'fatshark-hdo' => '\bhdo\b',
        'fatshark-dominator-hd3' => '\bdominator\b.*\bhd ?3\b|\bhd ?3\b.*\bdominator\b',
        'fatshark-dominator-hd2' => '\bdominator\b.*\bhd ?(?:v)?2\b',
        'fatshark-dominator-v3' => '\bdominator\b.*\bv3\b',
        'fatshark-attitude' => '\bfat ?shark\b.*\battitude\b',
        'fatshark-recon' => '\bfat ?shark\b.*\brecon\b',
        'fatshark-scout' => '\bfat ?shark\b.*\bscout\b',
        'fatshark-echo' => '\bfat ?shark\b.*\becho\b',
        'skyzone-cobra-x-v4' => '\bcobra x ?v4\b',
        'skyzone-cobra-x-v2' => '\bcobra x ?v2\b',
        'skyzone-cobra-x' => '\bcobra x\b',
        'skyzone-cobra-s' => '\bcobra (?:s|sd)\b',
        'skyzone-04x-pro' => '\b(?:sky ?zone\b.*\b(?:sky)?|sky)04x ?pro\b',
        'skyzone-04x-v2' => '\b(?:sky ?zone\b.*\b(?:sky)?|sky)04x ?v2\b',
        'skyzone-04x' => '\b(?:sky ?zone\b.*\b(?:sky)?|sky)04x\b',
        'skyzone-04o-pro' => '\b(?:sky ?zone\b.*\b(?:sky)?|sky)(?:04o|040) ?pro\b',
        'skyzone-04o' => '\b(?:sky ?zone\b.*\b(?:sky)?|sky)(?:04o|040)\b',
        'skyzone-04l' => '\b(?:sky ?zone\b.*\b(?:sky)?|sky)04l\b',
        'skyzone-03o' => '\b(?:sky ?zone\b.*\b(?:sky)?|sky)03[os]?\b',
        'skyzone-02' => '\b(?:sky ?zone\b.*\b(?:sky)?|sky)02[a-z]?\b',
        'skyzone-01' => '\bsky01\b',
        'eachine-ev800dm' => '\bev800dm\b',
        'eachine-ev800d' => '\bev800d\b',
        'eachine-ev800' => '\bev800\b',
        'eachine-ev300d' => '\bev300d\b',
        'eachine-ev300o' => '\bev300o\b',
        'eachine-ev200d' => '\bev200d\b',
        'eachine-ev100' => '\bev100\b',
        'betafpv-vr03' => '\bvr03\b',
        'betafpv-vr02' => '\bvr02\b',
        'orqa-fpv-one' => '\borqa\b',
        'fxt-viper' => '\bfxt viper\b',
        'caddx-vgr1' => '\bvgr1\b',
        'iflight-skyviz' => '\bsky ?viz\b',
    ];

    private const VIDEO = [
        'dji-o4-pro' => '\b[o0]4 ?(?:pro air ?unit|air ?unit pro|pro\b.*\b(?:vtx|camera))\b',
        'dji-o4' => '\b[o0]4 (?:lite )?air ?unit\b',
        'dji-o3' => '\b[o0]3 air ?unit\b',
        'caddx-vista' => '\bvista\b',
        'dji-air-unit' => '\bdji\b.*\bair ?unit\b',
        'walksnail-avatar-gt' => '\bavatar gt\b',
        'walksnail-avatar-gt2' => '\bavatar gt ?2\b',
        'walksnail-avatar-1s-mini' => '\bavatar\b.*\bmini 1s\b|\bavatar\b.*\b1s\b',
        'walksnail-avatar-pro' => '\bavatar\b.*\bpro\b',
        'walksnail-avatar-nano' => '\bavatar\b.*\bnano\b',
        'hdzero-whoop-lite' => '\bwhoop lite\b',
        'hdzero-freestyle-v2' => '\bhd ?zero\b.*\bfreestyle ?v2\b',
        'hdzero-freestyle' => '\bhd ?zero\b.*\bfreestyle\b',
        'hdzero-race-v3' => '\bhd ?zero\b.*\brace ?v3\b',
        'hdzero-eco-bundle' => '\bhd ?zero\b.*\beco\b',
        'rush-tank-solo' => '\brush\b.*\btank solo\b',
        'rush-tank-max-solo' => '\brush\b.*\bmax solo\b',
        'rush-tank-ultimate' => '\brush\b.*\btank (?:ii )?ultimate\b',
        'rush-tank-mini' => '\brush\b.*\btank mini\b',
        'rush-tank-racing' => '\brush\b.*\btank rac\w+\b',
        'tbs-unify-pro32-hv' => '\bunify\b.*\bpro ?32\b.*\bhv\b',
        'tbs-unify-pro32-nano' => '\bunify\b.*\bpro ?32\b.*\bnano\b',
        'tbs-unify-pro' => '\bunify\b',
        'speedybee-tx800' => '\btx ?800\b',
        'speedybee-tx1600' => '\btx ?1600\b',
        'speedybee-tx500' => '\bspeedy ?bee\b.*\btx ?500\b',
        'eachine-tx526' => '\btx526\b',
        'eachine-tx805' => '\btx805\b',
        'foxeer-reaper' => '\bfoxeer\b.*\breaper\b',
        'immersionrc-rapidfire' => '\bimmersion ?(?:rc)?\b.*\brapid ?fire\b|\brapid ?fire\b.*\b(?:module|goggles?|diversity|receiver)\b',
        'furiousfpv-true-d-v3-5' => '\btrue-?d\b.*\b(?:v ?3\.5|x)\b',
    ];

    private const CAMERAS = [
        'runcam-phoenix-2-sp-v3' => '\bphoenix 2 ?sp ?v3\b',
        'runcam-phoenix-2-sp-v4' => '\bphoenix 2 ?sp ?v4\b',
        'runcam-phoenix-2-sp-v5' => '\bphoenix 2 ?sp ?v5\b',
        'runcam-phoenix-2-sp' => '\bphoenix 2 ?sp\b',
        'runcam-phoenix-2-se' => '\bphoenix 2 ?se\b',
        'runcam-phoenix-2-nano' => '\bphoenix 2\b.*\bnano\b',
        'runcam-phoenix-2' => '\bphoenix 2\b',
        'runcam-racer-2' => '\bruncam racer 2\b',
        'runcam-racer' => '\bruncam racer\b',
        'runcam-eagle-3' => '\brun ?cam eagle 3\b',
        'runcam-eagle-2' => '\brun ?cam eagle 2\b',
        'runcam-swift-2' => '\brun ?cam swift 2\b',
        'runcam-split-4' => '\brun ?cam split 4\b',
        'runcam-split-3' => '\brun ?cam split 3\b',
        'runcam-thumb-pro' => '\brun ?cam thumb pro\b',
        'runcam-thumb-2' => '\brun ?cam thumb 2\b',
        'runcam-thumb' => '\brun ?cam thumb\b',
        'runcam-hybrid-2' => '\brun ?cam hybrid 2\b',
        'runcam-5-orange' => '\brun ?cam 5 orange\b',
        'runcam-5' => '\brun ?cam 5\b',
        'runcam-2' => '\brun ?cam 2\b',
        'runcam-6' => '\brun ?cam 6\b',
        'caddx-baby-ratel-2' => '\bbaby ratel 2\b',
        'caddx-ratel-pro' => '\bratel pro\b',
        'caddx-ratel-2' => '\bratel 2\b',
        'caddx-ratel' => '\bratel\b',
        'caddx-ant-nano' => '\bcaddx ?(?:fpv )?ant\b.*\bnano\b',
        'caddx-ant' => '\bcaddx ?(?:fpv )?ant\b',
        'caddx-nebula-pro' => '\bnebular? pro\b',
        'caddx-polar' => '\bcaddx\b.*\bpolar\b',
        'foxeer-predator-5' => '\bpredator ?(?:v ?)?5\b',
        'foxeer-predator' => '\bfoxeer\b.*\bpredator\b',
        'foxeer-razer' => '\bfoxeer\b.*\brazer\b',
        'foxeer-t-rex' => '\bfoxeer\b.*\bt-?rex\b',
        'foxeer-toothless-2' => '\btoothless 2\b',
        'foxeer-monster' => '\bfoxeer monster\b',
        'betafpv-c03' => '\bbetafpv c03\b',
        'iflight-racecam-r1' => '\brace ?cam r1\b',
    ];

    private const BOARDS = [
        'speedybee-f405-wing' => '\bspeedy ?bee\b.*\bf405\b.*\bwing\b',
        'speedybee-f405-v4' => '\bspeedy ?bee\b.*\bf405\b.*\bv4\b|\bspeedy ?bee\b.*\bv4\b.*\bf405\b',
        'speedybee-f405-v3' => '\bspeedy ?bee\b.*\bf405\b.*\bv3\b|\bspeedy ?bee\b.*\bv3\b.*\bf405\b',
        'speedybee-f405-v5' => '\bspeedy ?bee\b.*\bf405\b.*\bv5\b',
        'speedybee-f405-mini' => '\bspeedy ?bee\b.*\bf405\b.*\bmini\b',
        'speedybee-f405-aio' => '\bspeedy ?bee\b.*\bf405\b.*\baio\b',
        'speedybee-f7-v3' => '\bspeedy ?bee\b.*\bf7\b.*\bv3\b',
        'speedybee-f7-mini' => '\bspeedy ?bee\b.*\bf7\b.*\bmini\b',
        'speedybee-adapter-3' => '\bspeedy ?bee adapt[eo]r 3\b',
        'speedybee-adapter-4' => '\bspeedy ?bee adapt[eo]r 4\b',
        'matek-f405-wing-v2' => '\bmatek\w*\b.*\bf405[- ]?wing ?v2\b',
        'matek-f405-wing' => '\bmatek\w*\b.*\bf405[- ]?wing\b',
        'matek-f405-mini' => '\bmatek\w*\b.*\bf405[- ]?mini\b',
        'matek-f405-vtol' => '\bmatek\w*\b.*\bf405[- ]?vtol\b',
        'matek-f405-hdte' => '\bmatek\w*\b.*\bf405[- ]?hdte\b',
        'matek-f405-te' => '\bmatek\w*\b.*\bf405[- ]?te\b',
        'matek-f405-se' => '\bmatek\w*\b.*\bf405[- ]?se\b',
        'matek-f405-ctr' => '\bmatek\w*\b.*\bf405[- ]?ctr\b',
        'matek-f405-std' => '\bmatek\w*\b.*\bf405[- ]?std\b',
        'matek-f411-wse' => '\bmatek\w*\b.*\bf411[- ]?wse\b',
        'matek-f722-se' => '\bmatek\w*\b.*\bf722[- ]?se\b',
        'matek-f722-wing' => '\bmatek\w*\b.*\bf722[- ]?wing\b',
        'matek-h743-wing' => '\bmatek\w*\b.*\bh743[- ]?wing\b',
        'matek-h743-slim' => '\bmatek\w*\b.*\bh743[- ]?slim\b',
        'matek-m10q-5883' => '\bm10q-?5883\b',
        'mamba-f405-stack' => '\bf405 mamba stack\b|\bmamba f405\b.*\bstack\b',
        'betafpv-f405-20a' => '\bf405[- ]20a\b',
        'betafpv-matrix-5in1' => '\bbetafpv matrix 1s\b',
        'betafpv-f4-1s-12a-aio' => '\bbetafpv f4 1s 12a\b',
        'dji-naza-m-lite' => '\bnaza[- ]?m? ?lite\b',
        'dji-naza-m-v2' => '\bnaza[- ]?m? ?v2\b',
        'dji-a3-pro' => '\bdji a3 pro\b',
        'pixhawk-6c' => '\bpixhawk 6c\b',
        'pixhawk-6x' => '\bpixhawk 6x\b',
        'pixhawk-4' => '\bpixhawk 4\b',
        'pixhawk-2-4-8' => '\bpixhawk\b.*\b2\.4\.8\b',
        'cubepilot-cube-orange' => '\bcube ?\+? orange\b',
        'sequre-h743-v2' => '\bsequre h743 v2\b',
    ];

    private const RECEIVERS = [
        'radiomaster-rp1' => '\brp1\b',
        'radiomaster-rp2' => '\brp2\b',
        'radiomaster-rp3' => '\brp3\b',
        'radiomaster-rp4td' => '\brp4 ?td\b',
        'radiomaster-xr1' => '\bradio ?master\b.*\bxr1\b',
        'radiomaster-ranger-nano' => '\branger nano\b',
        'radiomaster-ranger-micro' => '\branger micro\b',
        'radiomaster-ranger' => '\bradio ?master\b.*\branger\b',
        'radiomaster-bandit' => '\bradio ?master\b.*\bbandit\b(?! (?:nano|micro))',
        'radiomaster-er4' => '\ber4\b',
        'radiomaster-er6' => '\ber6\b',
        'radiomaster-er8' => '\ber8\b',
        'happymodel-ep1' => '\bep1\b',
        'happymodel-ep2' => '\bep2\b',
        'happymodel-es900rx' => '\bes900 ?rx\b',
        'happymodel-es900tx' => '\bes900 ?tx\b',
        'happymodel-es24tx-slim-pro' => '\bes24 ?tx slim pro\b',
        'happymodel-es24tx' => '\bes24 ?tx\b',
        'happymodel-epw6' => '\bepw6\b',
        'tbs-crossfire-nano-rx' => '\bcrossfire\b.*\bnano\b.*\b(?:rx|receiver)\b',
        'tbs-crossfire-micro-tx-v2' => '\bcrossfire\b.*\bmicro tx ?v2\b',
        'tbs-crossfire-micro-tx' => '\bcrossfire\b.*\bmicro tx\b',
        'tbs-tracer-nano-rx' => '\btracer\b.*\bnano\b.*\b(?:rx|receiver)\b',
        'frsky-r-xsr' => '\br-?xsr\b',
        'frsky-xm-plus' => '\bxm ?(?:\+|plus)',
        'frsky-xsr' => '\bxsr\b',
        'frsky-x8r' => '\bx8r\b',
        'frsky-x6r' => '\bx6r\b',
        'frsky-x4r' => '\bx4r(?:-?sb)?\b',
        'frsky-rx8r-pro' => '\brx8r pro\b',
        'frsky-rx8r' => '\brx8r\b',
        'frsky-rx6r' => '\brx6r\b',
        'frsky-d4r-ii' => '\bd4r-?ii\b',
        'frsky-v8fr-ii' => '\bv8fr-?ii\b',
        'frsky-tfr6' => '\btfr6\b',
        'frsky-tfr8' => '\btfr8\b',
        'frsky-r9m-lite' => '\br9m lite\b',
        'frsky-r9m-2019' => '\br9m 2019\b',
        'frsky-r9m' => '\br9m\b',
        'flysky-fs-ia6b' => '\bia6b\b',
        'flysky-fs-ia10b' => '\bia10b\b',
        'flysky-fs-x6b' => '\bx6b\b',
        'irangex-irx4' => '\birx4\b',
        'irangex-irx6' => '\birx6\b',
    ];

    private const BATTERIES = [
        'dji-avata-360-battery' => '\bavata ?360\b.*\bbattery\b',
        'dji-avata-2-battery' => '\bavata ?2\b.*\bbattery\b(?! charg)',
        'dji-avata-2-charging-hub' => '\bavata ?2\b.*\bcharging hub\b',
        'dji-avata-1-battery' => '\bavata\b(?! ?(?:2|360)).*\bbattery\b(?! charg)',
        'dji-avata-1-charging-hub' => '\bavata\b(?! ?(?:2|360)).*\bcharging hub\b',
        'dji-fpv-battery' => '\bdji fpv\b.*\bbattery\b(?! charg)',
        'dji-goggles-battery' => '\bdji\b.*\bgoggles\b.*\bbattery\b',
    ];

    private const MODELS = [
        'fpv-radio' => self::RADIOS, 'fpv-goggles' => self::GOGGLES, 'fpv-video' => self::VIDEO,
        'fpv-camera' => self::CAMERAS, 'fpv-board' => self::BOARDS, 'fpv-receiver' => self::RECEIVERS,
    ];

    /** What each word in a title says the item is. The first one named is what is for sale. */
    private const NOUNS = [
        'fpv-extra' => '(?:carry(?:ing)?|hard|transport|travel|storage|drone|water\S*|custom\S*|shockproof|whoop|tinywhoop) (?:\w+ )?(?:case|bag|backpack|box)|cases?|bags?|backpacks?|handbag|covers?|cap|'
            . 'mounts?|brackets?|holders?|stands?|clips?|straps?|lanyards?|neck ?lace|screen protectors?|lens (?:films?|protect\w*)|films?|filters?|stickers?|skins?|'
            . 'guards?|protectors?|bumpers?|armou?r|bracers?|reinforcement|landing (?:pad|gear|feet)|vibration|o-?rings?|dampers?|dampening|screws?|standoffs?|'
            . 'cables?|cords?|leads?|wires?|connectors?|plugs?|adapt[eo]rs?(?! [34]\b)|extension|harness|pigtail|ribbon|gimbals?|stick ends?|encoders?|switch(?:es)?|buttons?|'
            . 'joysticks?|rockers?|canopy|canopies|ducts?|shell|housing|middle frame|face ?plate|foam|antenna (?:mounts?|holders?|clips?|supports?)|arms?|'
            . 'tools?|wrench|remover|puller|tester|simulators?|mats?|servos?|gears?|pinion|spares? (?:parts?|kit)|spare|replacement|upgrade kit|care refresh|t-?shirts?|memory card|books?|stickers',
        'fpv-battery' => 'fly ?more (?:battery )?kit|lipos?|li-?po|lihv|li-?ion|batter(?:y|ies)|chargers?|charging (?:hub|dock|station)|\d{3,5} ?mah',
        'fpv-antenna' => 'antennas?|antennae?|aerials?',
        'fpv-props' => 'props?|propellers?|propellors?|blades?',
        'fpv-board' => 'flight cont?r?ollers?|escs?|speed controllers?|stack|aio|pdb|power (?:hub|distribution)|u?bec|gps|naza|pixhawk|naze ?32|osd|speedy ?bee adapt[eo]r|circuit board|pcb|autopilot|buzzer|finder|flight cont\w+|compass|gyro(?:scope)?|brushless fc|brushed fc|fc',
        'fpv-motor' => 'motors?|\d{3,5} ?kv|kv ?\d{3,5}',
        'fpv-video' => 'air ?units?|vtx|video transmitters?|av (?:wireless )?(?:fpv )?transmitters?|5\.8 ?ghz (?:\w+ ){0,3}transmitters?|(?:vrx|video) (?:receivers?|diversity)|vrx|rx ?port(?: 3\.0)?|receiver (?:board|module)|dvr(?: module)|rapid ?fire|vista|images transmission|recording boa?rd',
        'fpv-camera' => '(?:fpv |micro |nano |mini |action |thermal |racing )*cam(?:era)?s?(?! drone| quad)|ratel|lens(?:es)?',
        'fpv-goggles' => 'goggles?|headset|vr glasses|fpv glasses|box ?pro|dominator|hdo ?[23]?',
        'fpv-receiver' => 'receivers?|rx|tx modules?|multi-?protocol (?:tx )?modules?|(?:transmitter|telemetry|elrs|crossfire) modules?|modules?|micro tx|es24 ?tx|es900 ?tx|r9m|tracer',
        'fpv-radio' => 'transmitters?|radio(?! ?(?:master|link))|remote controll?ers?|controllers?|motion controllers?|(?:rc )?motion [23]|remote control',
        'fpv-frame' => 'frames?|frame ?kits?|base ?plates?|top ?plates?',
        'fpv-drone' => '(?:(?:micro|racing|racer|freestyle|whoop|cinewhoop|fpv|mini) )*(?:drones?|quadcopters?|quads?)(?! ?(?:(?:drone|quadcopter|quad) )?(?:frames?|lens|protective|original|motors?|props?|propellers?|parts|batter\w+|case|bag|antenna|camera|accessor\w+|goggles|receiver|controller|flight|arms?|esc|electronics|lot|spare|replacement|tool|backpack|pack|stack|air unit|racing|quadcopter motor)\b)|bnf|pnp|rtf|bind[- ]n[- ]fly|ready[- ]to[- ]fly|fly ?more|fly smart|combo|cinewhoop(?! (?:prop|frame|duct))',
    ];

    /** WiFi toys, camera drones and RC vehicles that turn up under "FPV". */
    private const TOY = '~\b(?:wi-?fi fpv|fpv wi-?fi|5g wi-?fi|rc cars?|remote control (?:car|boat|toy)|toy|kids|monster truck|off[- ]?road|drift|boats?|submarine|'
        . 'holy ?stone|syma|red5|hubsan|snaptain|potensic|deerc|chubory|4drc|mjx|udi|parrot|eachine e\d+|jjrc|visuo|cheerson|propel|ruko|simrex|'
        . 'e88|e99|s92|e58|optical flow|foldable|obstacle avoidance|altitude hold|air filter|mazda|hot wheels|traxxas|tamiya|axial|scx\d+|trx4m?|castle|wltoys|losi|arrma|robot|'
        . 'cctv|raspberry|arduino|t-?shirt|hoodie|car audio|dji (?:mini|mavic|air (?:2|3|2s|3s)|spark|phantom|inspire|neo|flip|f450|storm|matrice)|mini [2-5] (?:pro|se))\b~u';

    private const BUNDLE = '~\b(?:job ?lot|bulk|collection of|camera bundle|starter (?:bundle|kit|fpv kit)|drone setup|full setup|whole setup|drone lot|quadcopter lot|parts? (?:lot|bundle)|spare parts bundle|drones and accessories|bundle of)\b~u';

    /** Faults that the shared fault rules do not know; without them the listing would be priced as working. */
    private const FAULT = '~\bdefective\b|\b(?:video|usb) fault\b|\bnot detected\b|\bwater damaged?\b|\bno video\b|\bbox only\b|\btype (?:build|tiny)\b|\bmoblite\b~u';

    /** Small things made for a model, whatever other words the title uses. */
    private const EXTRA = '~\b(?:mount(?:s|ing)?|brackets?|holders?|filters?|armou?r|protectors?|protective|guards?|bumpers?|(?:lens|switch|dust|paddle) (?:covers?|caps?)|'
        . 'landing (?:pad|feet|gear)|bottom ?plate|face ?plate|foam|key ?(?:chain|ring)s?|strobe|lighting|coaxial|lanyard|neck ?lace|screen protector|replacement lens|'
        . '(?<!speedybee )(?<!goggle )adapt[eo]rs?|air ?speed|altitude sensor|pitot|body shell|middle frame|stands?|stickers?|neewer|lhpheix|goggles? x analog module|'
        . 'pack of \d+)\b~u';
    /** A spare from inside a drone, controller or goggles: "QX7 Transmitter Battery Cover Only" is not a QX7. */
    private const SPARE = '~\b(?:cables?|potentiometers?|buttons?|trim(?:mer)?s?|haptic|speaker|battery (?:cover|tray|door|lid)|(?:screen|front|back|side) panel|sliders?|slider switch|switch(?:es)?|'
        . 'hand pads?|grips?|throttle control|shift gate|gimbals? (?:led|backlight|cover|set)|backlight|mod upgrade|upgrade (?:kit|set)|spares|parts?(?! x)|flex|ribbon|heat ?sink|core board|core to|grill|trims?|shaft|'
        . 'bottom feet|feet|tripod|landing (?:pads?|gears?)|heightening|legs?|canopy|twin pack|corrective|myopia|lens(?:es)?|skin|wrap|decals?|bay doors?|doors?|head ?band|face ?pads?|padding|pads?|'
        . 'vision sensor|sensor module|positioning module|charge?rs?|chager|blades?|body protection|organi[sz]er|fit kit|main ?board|rf board|internal|no screen|lcd screen$|gimbal(?= \( oem)|gimble|'
        . 'screws?|dust|cap|caps|(?<!cnc )shell|housing|board only|replacement|repair service|tool|manual|box only|insert|tray|hinge|motor arm|arms?|plug|dongle|for parts only from)\b~u';
    private const CASE = '~^(?:(?!batter|goggles|controller).)*\b(?:case|bag|backpack)s?\b~u';

    private const MOTOR_BRANDS = 'emax|xing|iflight|t-?motor|t-?hobby|brother ?hobby|betafpv|happy ?model|lumenier|geprc|speedybee|eachine|darwin ?fpv|axisflying|axis flying|foxeer|flywoo|racerstar|rcinpower|flyfish ?rc|diatone|mamba|sunnysky|thefpv|dys|hypetrain|ethix';
    private const BATTERY_BRANDS = 'tattu|cnhl|gnb|gaoneng|ovonic|betafpv|geprc|iflight|auline|dogcom|rdq|bonka|turnigy|speedybee|happymodel|emax|zeee|hrb|gens ace';

    /** @return array{model_key: string, item_type: string} */
    public static function classify(array $attrs, string $titleText): array
    {
        $title = self::plain($titleText);
        $type = self::type($title);
        $key = preg_match(self::FAULT, $title) ? '' : self::key($title, $type);
        if ($type === 'fpv-other' && $key !== '') {
            // The model says what it is when no other word does: "Flysky FS-i6X 2.4GHz".
            $type = 'fpv-' . explode('-', $key)[1];
        }
        return ['model_key' => $key === '' ? 'unknown' : $key, 'item_type' => $type];
    }

    private static function plain(string $text): string
    {
        $text = mb_strtolower(strtr($text, ['’' => "'", '–' => ' - ', '—' => ' - ', "\u{00A0}" => ' ', '™' => ' ', '®' => ' ', '（' => ' ', '）' => ' ', '(' => ' ( ', ')' => ' ) ', '_' => ' ']));
        $text = preg_replace([
            '~\bbeta ?(?:fpv|flight fpv)\b~u', '~\brun cam\b~u', '~\bfat shark\b~u', '~\bhd zero\b~u', '~\bcadd?x ?fpv\b~u', '~\bhappy model\b~u', '~\bteam ?black ?sheep\b~u',
            '~\bavata ii\b~u', '~\bpavo ?pico i\|~u', '~\b(meteor ?\d\d) ?pro(?=ii|2)~u', '~\bfr ?sky\b~u', '~\bmeteor (\d\d)~u', '~\b(\d\d)pro\b~u', '~\s+~u',
        ], ['betafpv', 'runcam', 'fatshark', 'hdzero', 'caddx', 'happymodel', 'tbs', 'avata 2', 'pavo pico ii', '$1 pro ', 'frsky', 'meteor$1', '$1 pro', ' '], $text) ?? '';
        return trim($text);
    }

    private static function has(string $pattern, string $text): bool
    {
        return preg_match('~' . $pattern . '~u', $text) === 1;
    }

    /** The first model in the table that the text names. */
    private static function model(array $table, string $text): string
    {
        foreach ($table as $model => $pattern) {
            if (preg_match('~' . $pattern . '~u', $text)) {
                return $model;
            }
        }
        return '';
    }

    private static function type(string $title): string
    {
        $drone = self::model(self::DJI, $title) . self::model(self::DRONES, $title);
        $named = $drone !== '';
        foreach (self::MODELS as $table) {
            $named = $named || self::model($table, $title) !== '';
        }
        if (!$named && preg_match(self::TOY, $title)) {
            return 'fpv-toy';
        }
        if (preg_match(self::BUNDLE, $title)) {
            return 'fpv-bundle';
        }
        if (self::has('^\W*(?:for|compatible|replacement|3d[ -]print\w*)\b|\b3d[ -]print\w*|\btpu\b', $title)) {
            // "For BETAFPV Air65 Frame" is still a frame; anything less certain is an extra.
            $part = self::noun(preg_replace('~\b(?:for|compatible|replacement)\b~u', ' ', $title) ?? $title)[0];
            return in_array($part, ['fpv-frame', 'fpv-props', 'fpv-battery', 'fpv-antenna', 'fpv-motor', 'fpv-board'], true)
                && !self::has('\b3d[ -]print|\btpu\b', $title) ? $part : 'fpv-extra';
        }
        $head = self::withoutContents($title);
        $start = explode(',', $head)[0];
        if ((preg_match(self::EXTRA, $start) && !self::has('\bspeedy ?bee adapt[eo]r [34]\b', $start)) || preg_match('~\bpack of \d+$~u', $title)
            || ($named && (preg_match(self::CASE, $start) || preg_match('~\b(?:carry|hard|travel) case\b(?! bundle)~u', $start) && !self::has('batter|goggles', $start)))
        ) {
            return 'fpv-extra';
        }
        [$type] = self::noun($head);
        if (in_array($type, ['fpv-drone', 'fpv-radio', 'fpv-goggles', 'fpv-video', ''], true) && $named
            && self::has(substr(self::SPARE, 1, -2), $start) && !self::has('\b(?:hall|rdc90|cnc|ag01|ag02)\b.*\bgimbals?\b', $start)
        ) {
            return 'fpv-extra';
        }
        $drone = self::model(self::DJI, $head) . self::model(self::DRONES, $head);
        // "Meteor75 Pro II O4 Wide Whoop" says nothing else; "Defender 25 O3 Air Unit Drone" is not the air unit.
        if ($drone !== '' && ($type === '' || ($type === 'fpv-video' && self::has('\b(?:drone|quad|quadcopter)\b', $head)))) {
            return 'fpv-drone';
        }
        return $type === '' ? 'fpv-other' : $type;
    }

    /** Leaves out what comes with the item, what it does not have, and what it is for. */
    private static function withoutContents(string $title): string
    {
        $head = preg_replace([
            '~\b(?:no|without|missing|not included|excluding)\b.*$~u',
            '~(?<=\S)\s*(?:(?<=\s)\+|\bwith\b|\bw/|\binc(?:l\w*|\b)|\bcomes\b|&|\bplus\b(?! transmitter| \(| 2\.4| x9d))(?=.).*$~u',
            '~(?<=\w )\bfor\b.*$~u',
        ], ' ', $title) ?? $title;
        // A title that starts with its contents ("Goggles and controller for Avata") keeps them.
        return mb_strlen(trim($head)) < 6 ? $title : $head;
    }

    /** @return array{0: string, 1: int} type and position of the first word that says what the item is */
    private static function noun(string $text): array
    {
        $best = '';
        $at = PHP_INT_MAX;
        $length = 0;
        foreach (self::NOUNS as $type => $pattern) {
            if (preg_match('~(?<![\w-])(?:' . $pattern . ')(?!\w)~u', $text, $match, PREG_OFFSET_CAPTURE)) {
                [$word, $offset] = $match[0];
                if ($offset < $at || ($offset === $at && strlen($word) > $length)) {
                    [$best, $at, $length] = [$type, $offset, strlen($word)];
                }
            }
        }
        return [$best, $at];
    }

    private static function key(string $title, string $type): string
    {
        $model = match ($type) {
            'fpv-drone' => self::drone($title),
            'fpv-motor' => self::motor($title),
            'fpv-battery' => self::battery($title),
            'fpv-radio' => self::radio($title),
            'fpv-goggles' => self::alone($title, ['fpv-radio', 'fpv-drone']) ? self::model(self::GOGGLES, $title) : '',
            'fpv-camera' => self::camera($title),
            'fpv-video' => self::video($title),
            'fpv-board' => self::board($title),
            'fpv-receiver' => self::receiver($title),
            'fpv-other' => '',
            default => '',
        };
        if ($type === 'fpv-other') {
            foreach (self::MODELS as $other => $table) {
                if (self::model($table, self::withoutContents($title)) !== '') {
                    return self::key($title, $other);
                }
            }
        }
        return $model === '' ? '' : $type . '-' . $model;
    }

    /** False when the title also names a model of another main item, which makes it a bundle. */
    private static function alone(string $title, array $others): bool
    {
        $text = preg_replace('~\b(?:for|compatible with|fits?)\b.*$~u', ' ', $title) ?? $title;
        foreach ($others as $type) {
            if ($type === 'fpv-drone' ? self::model(self::DJI + self::DRONES, $text) !== '' && !self::has('\bcompatible\b', $title)
                : self::model(self::MODELS[$type], $text) !== '') {
                return false;
            }
        }
        return true;
    }

    private static function drone(string $title): string
    {
        $dji = self::model(self::DJI, $title);
        if ($dji !== '') {
            if (self::has('\b(?:fc7bmc|spark|mavic|mini|neo|and avata)\b', $title)) {
                return '';
            }
            $only = self::has('\b(?:drone|aircraft|body|unit|craft)\W{0,3}only\b|\bonly (?:the )?drone\b|\b(?:no|without) (?:goggles|controller|remote)\b', $title);
            $goggles = self::has('\bgoggles?\b|\bpro[- ]?view\b|\bfly ?smart\b|\bfull set\b|\bexplorer combo\b', $title);
            $more = self::has('\bfly ?more\b|\bfly ?smart\b|\b(?:3|three) ?x? ?batter', $title);
            return $dji . match (true) {
                $only => '-drone-only',
                $more => '-fly-more-combo',
                $goggles || self::has('\bcombo\b', $title) => '-combo',
                default => '-contents-unstated',
            };
        }
        $model = self::model(self::DRONES, $title);
        if ($model === '') {
            return '';
        }
        // Cetus and Aquila are sold as complete kits, drone alone or not.
        if (self::has('cetus|aquila|tinyhawk', $model)) {
            return $model . (self::has('\bkit\b|\bgoggles?\b|\brtf\b|\bready[- ]to[- ]fly\b', $title) ? '-kit' : '');
        }
        $radio = self::model(array_diff_key(self::RADIOS, ['radiomaster-tx15' => 1]), $title) !== '';
        if ($radio || self::has('\b(?:goggles?|rtf|rtr|transmitter|bundle|setup)\b', $title)) {
            return '';
        }
        $video = match (true) {
            self::has('\b(?:no|without) (?:\w+ )?(?:[o0][34]|air unit|vtx)\b', $title) => '-no-video',
            self::has('\b[o0]4 ?(?:air unit )?pro\b', $title) => '-o4-pro',
            self::has('\b[o0]4\b', $title) => '-o4',
            self::has('\b[o0]3\b', $title) => '-o3',
            self::has('\bhdzero\b', $title) => '-hdzero',
            self::has('\b(?:walksnail|avatar)\b', $title) => '-walksnail',
            self::has('\b(?:vista|air unit)\b', $title) => '-vista',
            self::has('\bwtfpv\b', $title) => '-no-video',
            self::has('\banalog(?:ue)?\b', $title) => '-analog',
            default => '',
        };
        return $model . $video;
    }

    private static function radio(string $title): string
    {
        $model = self::model(self::RADIOS, $title);
        if ($model === '' || !self::alone($title, ['fpv-goggles', 'fpv-drone'])) {
            return '';
        }
        // A controller sold with a separate long-range module is a bundle.
        if (self::has('\bshell\b|\birx\d\b|\bmicro tx\b|\bes24 ?tx\b|\bes900 ?tx\b|\br9m\b|\branger\b|\b4-in-1 elrs\b', $title)) {
            return '';
        }
        if (!self::has('^(?:radiomaster|jumper|betafpv)', $model)) {
            return $model;
        }
        return $model . match (true) {
            self::has('\b(?:elrs|expresslrs|express lrs)\b', $title) => '-elrs',
            self::has('\b(?:4[- ]?in[- ]?1|multi ?protocol|4-1|mpm)\b', $title) => '-4in1',
            self::has('\b(?:cc2500|frsky)\b', $title) => '-cc2500',
            default => '',
        };
    }

    private static function receiver(string $title): string
    {
        $model = self::model(self::RECEIVERS, self::withoutContents($title));
        // A choice of two, or a module sold with its receiver.
        if (self::has('\ber\d\b.*\ber\d\b|\bmicro tx\b.*\breceiver\b', $title)) {
            return '';
        }
        return self::packOf($model, $title);
    }

    private static function camera(string $title): string
    {
        $model = self::model(self::CAMERAS, $title);
        // A camera sold with its transmitter is a video kit.
        if ($model === '' || self::has('\b(?:vtx|air unit|vista|case|lens (?:cap|cover)|memory)\b', $title)) {
            return '';
        }
        return self::packOf($model, $title);
    }

    private static function video(string $title): string
    {
        $model = self::model(self::VIDEO, $title);
        if ($model === 'walksnail-avatar-gt' && self::has('\bgt ?2\b', $title)) {
            $model = 'walksnail-avatar-gt2';
        }
        if ($model === '' || !self::alone($title, ['fpv-radio']) || self::has('\b(?:wing|silverlit|servo)\b', $title)) {
            return '';
        }
        // The bare Vista sells for less than one with its camera.
        $camera = $model === 'caddx-vista' || $model === 'dji-air-unit' || str_starts_with($model, 'hdzero')
            ? (self::has('\bcam(?:era)?\b|\bnebula\w*\b|\bkit\b', $title) && !self::has('\b(?:no|without) camera\b', $title) ? '-with-camera' : '') : '';
        return self::packOf($model . $camera, $title);
    }

    private static function board(string $title): string
    {
        $model = self::model(self::BOARDS, $title);
        if ($model === '' || self::has('\bflame ?wheel\b|\bf[45]50\b', $title)) {
            return '';
        }
        $esc = self::has('\besc\b', $title);
        $stack = self::has('\bstack\b', $title) || ($esc && self::has('\b(?:flight controller|fc)\b', $title));
        if (!str_contains($model, 'stack') && !self::has('adapter|naza|cube|pixhawk|aio', $model)) {
            $model .= $stack ? '-stack' : ($esc ? '-esc' : '');
        }
        if (str_starts_with($model, 'pixhawk') && self::has('\bgps\b', $title)) {
            $model .= '-with-gps';
        }
        return self::has('^\W*\d ?x\b', $title) ? self::packOf($model, $title) : $model;
    }

    /** "emax-eco-2207-1700kv-x4": make, size, speed and how many, because sets of four outsell singles. */
    private static function motor(string $title): string
    {
        if (!preg_match('~(?<![\w-])(' . self::MOTOR_BRANDS . ')(?!\w)~u', $title, $brand)
            || !preg_match('~(?<!\d)(?:[a-z]{0,2})((?:0[78]|1[0-9]|2[0-9]|3[0-9]|4[0-9])\d\d(?:\.\d)?)(?![\d.]| ?kv| ?mah)~u', $title, $size)
        ) {
            return '';
        }
        preg_match_all('~(?<![\d/])(\d{3,5}) ?kv\b|\bkv ?(\d{3,5})\b~u', $title, $speeds, PREG_SET_ORDER);
        $kv = array_unique(array_map(static fn(array $match): string => $match[2] ?? $match[1], $speeds));
        // Several speeds are a listing with a choice.
        if (count($kv) !== 1 || self::has('\bkv ?\d{3,5}[ /]+\d{4}\b', $title) || self::has('\bfor\b.*\b' . $brand[1] . '\b', $title)) {
            return '';
        }
        $name = str_replace([' ', '-'], '', $brand[1]);
        if (($name === 'xing' || $name === 'iflight') && preg_match('~\bxing ?(2?)\b~u', $title, $xing)) {
            $name = 'iflight-xing' . $xing[1];
        }
        return self::packOf($name . '-' . str_replace('.', '-', $size[1]) . '-' . reset($kv) . 'kv', $title, true);
    }

    private static function battery(string $title): string
    {
        $model = self::model(self::BATTERIES, $title);
        if ((self::has('\bchargers?\b', $title) && !str_contains($model, 'hub')) || self::has('\bkit\b', $title) || (str_contains($model, 'hub') && self::has('\bbatteries\b', $title))) {
            return '';
        }
        if ($model !== '') {
            return self::has('\b(?:genuine|official|original|dji)\b', $title) ? self::packOf($model, $title) : '';
        }
        preg_match_all('~\b(\d{3,5}) ?ma?ha?\b~u', $title, $capacity);
        preg_match_all('~\b([1-8]) ?s\b(?! ?\d?\d?p\b)~u', $title, $cells);
        if (!preg_match('~(?<![\w-])(' . self::BATTERY_BRANDS . ')(?!\w)~u', $title, $brand)
            || self::has('\d ?(?:hv )?/ ?\d{3,5} ?mah\b', $title)
            || count(array_unique($capacity[1])) !== 1 || count(array_unique($cells[1])) !== 1
        ) {
            return '';
        }
        $name = $brand[1] === 'gnb' ? 'gaoneng' : str_replace(' ', '', $brand[1]);
        return self::packOf($name . '-' . $capacity[1][0] . 'mah-' . $cells[1][0] . 's', $title);
    }

    /** Adds "-x4" when the title says there are several. Motors with no count given are left without one. */
    private static function packOf(string $model, string $title, bool $single = false): string
    {
        if ($model === '') {
            return '';
        }
        $numbers = ['two' => 2, 'pair' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6];
        $count = 0;
        if (preg_match('~^\W*(\d{1,2}) ?(?:x|pcs?|pieces?)\b|\bset of (\d|four|two)\b|\b(\d{1,2}) ?(?:pcs?|pack)\b|\b(pair|two|three|four) (?!channel|in\b)|(?:(?<=\s)|^)x ?(\d)\b(?![.\w]| ?(?:\d|esc|x\d))|^\W*(\d) (?=[a-z])|\bw(4)\b|[(\s](\d) ?x (?!\d)~u', $title, $match)) {
            $found = (string)array_values(array_filter(array_slice($match, 1), static fn(string $value): bool => $value !== ''))[0];
            $count = $numbers[$found] ?? (int)$found;
        }
        return $model . ($count > 1 && $count <= 12 ? '-x' . $count : ($single && $count === 1 ? '-x1' : ''));
    }
}
