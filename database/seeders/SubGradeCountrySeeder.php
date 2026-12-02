<?php

namespace Database\Seeders;

use App\Models\Country;
use App\Models\SubGrade;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SubGradeCountrySeeder extends Seeder
{
    public function run(): void
    {
        $locationAliases = [
            'افغانستان' => ['Afghanistan', 'افغانستان'],
            'پاکستان' => ['Pakistan', 'پاکستان'],
            'ترکیه' => ['Turkey', 'Turkiye', 'Türkiye', 'ترکیه'],
        ];

        $countryIds = Country::query()
            ->whereIn('name', array_keys($locationAliases))
            ->pluck('id', 'name');

        $countryIdByLocation = collect($locationAliases)
            ->flatMap(function (array $aliases, string $countryName) use ($countryIds) {
                $countryId = $countryIds->get($countryName);

                if (! $countryId) {
                    return [];
                }

                return collect($aliases)->mapWithKeys(
                    fn (string $alias) => [$this->normalizeLocation($alias) => $countryId],
                );
            });

        SubGrade::query()
            ->select(['id', 'location'])
            ->chunkById(500, function ($subGrades) use ($countryIdByLocation) {
                $subGrades
                    ->groupBy(function (SubGrade $subGrade) use ($countryIdByLocation) {
                        return $countryIdByLocation->get(
                            $this->normalizeLocation($subGrade->location),
                        );
                    })
                    ->each(function ($subGrades, $countryId) {
                        if (! $countryId) {
                            return;
                        }

                        SubGrade::query()
                            ->whereIn('id', $subGrades->pluck('id'))
                            ->update(['country_id' => $countryId]);
                    });
            });
    }

    private function normalizeLocation(?string $location): string
    {
        return Str::lower(trim($location ?? ''));
    }
}
