<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Country;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $countries = json_decode(file_get_contents(__DIR__.'/countries.json'), true, flags: JSON_THROW_ON_ERROR);
            Country::upsert(array_map(fn ($name) => ['country' => $name], $countries), ['country'], ['country']);

            foreach (['Music', 'Gaming', 'News', 'Movies', 'Sports', 'Technology', 'Education',
                'Fashion', 'Entertainment', 'Vlogs', 'Science', 'Travel'] as $name) {
                Category::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name]);
            }
        });
    }
}
