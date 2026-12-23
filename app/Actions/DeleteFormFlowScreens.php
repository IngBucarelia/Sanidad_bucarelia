<?php

namespace App\Actions;

use App\Models\FormScreen;
use App\Models\FormScreenOption;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DeleteFormFlowScreens
{
    public function deleteScreenAndBranches(FormScreen $screen): void
    {
        $this->deleteTrees([(int) $screen->id]);
    }

    /**
     * @param  list<int>  $optionIds
     */
    public function deleteBranchesForOptions(array $optionIds): void
    {
        $optionIds = array_values(array_unique(array_filter(array_map('intval', $optionIds))));

        if ($optionIds === []) {
            return;
        }

        $rootIds = FormScreen::query()
            ->whereIn('branch_option_id', $optionIds)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $this->deleteTrees($rootIds);
    }

    /**
     * @param  list<int>  $catalogItemIds
     */
    public function deleteBranchesForCatalogItems(array $catalogItemIds): void
    {
        $catalogItemIds = array_values(array_unique(array_filter(array_map('intval', $catalogItemIds))));

        if ($catalogItemIds === []) {
            return;
        }

        $rootIds = FormScreen::query()
            ->whereIn('branch_catalog_item_id', $catalogItemIds)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $this->deleteTrees($rootIds);
    }

    /**
     * @param  list<int>  $rootScreenIds
     */
    private function deleteTrees(array $rootScreenIds): void
    {
        $rootScreenIds = array_values(array_unique(array_filter(array_map('intval', $rootScreenIds))));

        if ($rootScreenIds === []) {
            return;
        }

        $allIds = [];
        $frontier = $rootScreenIds;

        while ($frontier !== []) {
            $frontier = array_values(array_filter(
                $frontier,
                static fn (int $id): bool => ! in_array($id, $allIds, true),
            ));

            if ($frontier === []) {
                break;
            }

            $allIds = array_merge($allIds, $frontier);

            $frontier = FormScreen::query()
                ->whereIn('branch_owner_screen_id', $frontier)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
        }

        if ($allIds === []) {
            return;
        }

        $imagePaths = FormScreenOption::query()
            ->whereIn('form_screen_id', $allIds)
            ->whereNotNull('image_path')
            ->pluck('image_path')
            ->filter()
            ->unique()
            ->values()
            ->all();

        DB::transaction(function () use ($allIds): void {
            foreach (array_chunk(array_reverse($allIds), 100) as $chunk) {
                FormScreen::query()->whereIn('id', $chunk)->delete();
            }
        });

        foreach ($imagePaths as $path) {
            $stillUsed = FormScreenOption::query()
                ->where('image_path', $path)
                ->exists();

            if (! $stillUsed) {
                Storage::disk('public')->delete($path);
            }
        }
    }
}
