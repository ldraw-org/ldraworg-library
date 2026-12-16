<?php

namespace App\Services\Menu;

use App\Models\ReviewSummary;
use App\Services\Menu\Enums\AdminNavItem;
use App\Services\Menu\Enums\LibraryNavItem;
use App\Services\Menu\Enums\OtherNavItem;
use App\Services\Menu\Enums\TrackerNavItem;

class MenuRegistry
{
    /**
     * The links to each area of the site, shown above every area's own menu.
     *
     * @return list<LibraryNavItem>
     */
    public static function sections(): array
    {
        return [
            LibraryNavItem::LdrawOrg,
            LibraryNavItem::Library,
            LibraryNavItem::PartTracker,
            LibraryNavItem::Omr,
            LibraryNavItem::Documentation,
        ];
    }

    /**
     * The section a page belongs to, from the menu type its layout passes.
     */
    public static function section(string $type): ?LibraryNavItem
    {
        return match ($type) {
            'library' => LibraryNavItem::Library,
            'tracker' => LibraryNavItem::PartTracker,
            'omr' => LibraryNavItem::Omr,
            'documentation' => LibraryNavItem::Documentation,
            default => null,
        };
    }

    public static function library(): array
    {
        return [
            TrackerNavItem::PartList,
            LibraryNavItem::LatestUpdate,
            LibraryNavItem::Updates,
            ['label' => 'Tools', 'children' => [
                LibraryNavItem::PbgGenerator,
                LibraryNavItem::ModelViewer,
                LibraryNavItem::UserList,
            ]],
        ];
    }

    public static function tracker(): array
    {
        return [
            TrackerNavItem::Submit,
            TrackerNavItem::PartList,
            TrackerNavItem::PartActivity,
            TrackerNavItem::WeeklyParts,
            ['label' => 'Other', 'children' => [
                ['label' => 'Downloads', 'children' => [
                    OtherNavItem::UnofficialPartZip,
                    OtherNavItem::DailySubmitsZip,
                ]],
                ['label' => 'Review Summaries', 'children' => self::getSummaries()],
                TrackerNavItem::CategoryList,
                TrackerNavItem::PartSummary,
                TrackerNavItem::StickerSheets,
                TrackerNavItem::TorsoHelper,
                TrackerNavItem::PartFileCheck,
                TrackerNavItem::NextUpdate,
                TrackerNavItem::TrackerHistory,
            ]],
        ];
    }

    public static function omr(): array
    {
        return [
            OtherNavItem::SetList,
            OtherNavItem::MakeCompliant,
            OtherNavItem::AddModel,
        ];
    }

    public static function documentation(): array
    {
        return [];
    }

    public static function admin(): array
    {
        return [
            ['label' => 'Library General', 'children' => [
                AdminNavItem::SiteSettings,
                AdminNavItem::LdConfigEdit,
                AdminNavItem::AltEdgeOverrideManage,
                AdminNavItem::KeywordManage,
                AdminNavItem::UnknownPartNumberManage,
                AdminNavItem::PartReleaseManage,
            ]],
            ['label' => 'Users', 'children' => [
                AdminNavItem::UsersManage,
                AdminNavItem::RolesManage,
            ]],
            ['label' => 'Documentation', 'children' => [
                AdminNavItem::DocumentationManage,
                AdminNavItem::DocumentationCategoryManage,
            ]],
            AdminNavItem::ReviewSummariesManage,
        ];
    }

    protected static function getSummaries(): array
    {
        return ReviewSummary::ordered()->get()->map(fn ($s) => [
            'label' => $s->header,
            'link' => route('tracker.summary.view', $s),
        ])->toArray();
    }
}
