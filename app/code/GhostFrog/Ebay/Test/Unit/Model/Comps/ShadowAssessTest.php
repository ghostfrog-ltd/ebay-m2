<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Test\Unit\Model\Comps;

use GhostFrog\Ebay\Model\Comps\Eligibility;
use GhostFrog\Ebay\Model\ModelKey\AppleDevices;
use GhostFrog\Ebay\Model\ModelKey\AppleMac;
use GhostFrog\Ebay\Model\ModelKey\Classifier;
use PHPUnit\Framework\TestCase;

/** Shadow assesses every listing with a known model key, grading what core's comparable groups leave out. */
final class ShadowAssessTest extends TestCase
{
    private const TITLE = 'Nintendo Switch OLED Model HEG-001 White Console';

    private Eligibility $eligibility;
    private string $key;

    protected function setUp(): void
    {
        $classifier = new Classifier(new AppleMac(), new AppleDevices());
        $this->eligibility = new Eligibility($classifier);
        $this->key = $classifier->key('ebay-consoles', self::TITLE, []);
        self::assertStringNotContainsString('unknown', $this->key);
    }

    public function testCleanListingMatchesCoreGroupWithNoFlags(): void
    {
        $listing = $this->listing();
        self::assertSame([$this->key, 'B'], $this->eligibility->group($listing));
        self::assertSame([$this->key, 'B', []], $this->eligibility->assess($listing));
    }

    public function testScreenProtectorInItemSpecificsIsAssessedAsWorking(): void
    {
        $listing = $this->listing(['raw_attrs' => json_encode(['Features' => 'Comes with screen protector'])]);
        self::assertNull($this->eligibility->group($listing));
        self::assertSame([$this->key, 'B', ['mentions: screen protector (item specifics)']],
            $this->eligibility->assess($listing));
    }

    public function testConditionReviewIsFlaggedNotDropped(): void
    {
        $listing = $this->listing(['text_review' => 1, 'text_grade' => 'A', 'condition_grade' => 'A']);
        self::assertNull($this->eligibility->group($listing));
        self::assertSame([$this->key, 'A', ['text_condition_check_wants_review']], $this->eligibility->assess($listing));
    }

    public function testFaultWordingOnlyInDescriptionIsFaulty(): void
    {
        $listing = $this->listing(['raw_attrs' => json_encode(['Trading Description' => 'Left joy-con has stick drift'])]);
        self::assertNull($this->eligibility->group($listing));
        self::assertSame([$this->key, 'F', ['fault_wording_in_description']], $this->eligibility->assess($listing));
    }

    public function testSevereDamageGradeIsFaulty(): void
    {
        $listing = $this->listing(['condition_grade' => 'D']);
        self::assertNull($this->eligibility->group($listing));
        self::assertSame([$this->key, 'F', ['severe_damage_grade']], $this->eligibility->assess($listing));
    }

    public function testUnknownKeyAndOwnerMarkDownStayOut(): void
    {
        self::assertNull($this->eligibility->assess($this->listing(['model_key' => 'unknown-console'])));
        self::assertNull($this->eligibility->assess($this->listing(['review_action' => 'down'])));
    }

    private function listing(array $changes = []): array
    {
        return $changes + [
            'model_key' => $this->key, 'title' => self::TITLE, 'raw_attrs' => '{}', 'source' => 'ebay-consoles',
            'condition_grade' => 'B', 'text_grade' => null, 'text_review' => 0, 'visual_grade' => null,
            'visual_review' => 0, 'review_action' => null,
        ];
    }
}
