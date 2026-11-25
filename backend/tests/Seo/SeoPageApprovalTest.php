<?php

declare(strict_types=1);

namespace App\Tests\Seo;

use App\Entity\SeoPage;
use PHPUnit\Framework\TestCase;

final class SeoPageApprovalTest extends TestCase
{
    private const CONTENT = [
        'title' => 'Titre',
        'metaDescription' => 'Description',
        'h1' => 'Titre',
        'intro' => 'Intro',
        'sections' => [],
        'faq' => [],
    ];

    private function page(): SeoPage
    {
        return new SeoPage('player:1', 'joueur-test', SeoPage::TYPE_PLAYER);
    }

    public function testPageAwaitingReviewIsPublishedButNotIndexable(): void
    {
        $page = $this->page()->publish(self::CONTENT, [], [], 'm', false);

        self::assertTrue($page->isPublished());
        self::assertFalse($page->isIndexable());
        self::assertNull($page->getApprovedAt());
    }

    public function testApprovalMakesPageIndexable(): void
    {
        $page = $this->page()->publish(self::CONTENT, [], [], 'm', false)->approve();

        self::assertTrue($page->isIndexable());
        self::assertNotNull($page->getApprovedAt());
    }

    public function testPublishingWithoutReviewIsIndexableAtOnce(): void
    {
        $page = $this->page()->publish(self::CONTENT, [], [], 'm', true);

        self::assertTrue($page->isIndexable());
    }

    public function testWithdrawnPageIsNeitherPublishedNorIndexable(): void
    {
        $page = $this->page()->publish(self::CONTENT, [], [], 'm', true)->withdraw('Retirée après relecture.');

        self::assertFalse($page->isPublished());
        self::assertFalse($page->isIndexable());
        self::assertSame('Retirée après relecture.', $page->getRejectionReason());
    }

    public function testRejectedPageCannotBeApproved(): void
    {
        $page = $this->page()->reject('nombre inventé', [], 'm')->approve();

        self::assertFalse($page->isIndexable());
    }
}
