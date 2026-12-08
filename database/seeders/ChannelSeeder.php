<?php

namespace Database\Seeders;

use App\Models\Channel;
use Illuminate\Database\Seeder;

class ChannelSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (['BSI', 'Mandiri', 'e-commerce'] as $channelName) {
            Channel::query()->firstOrCreate(
                ['channel_name' => $channelName],
                ['status' => 'active']
            );
        }
    }
}
