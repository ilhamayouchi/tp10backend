<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Client;
use App\Models\Order;
use App\Models\Product;
use App\Services\OrderService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $info = Category::firstOrCreate(['name' => 'Informatique'], ['description' => 'Ordinateurs et composants']);
        $access = Category::firstOrCreate(['name' => 'Accessoires'], ['description' => 'Périphériques']);
        $media = Category::firstOrCreate(['name' => 'Multimédia'], ['description' => 'Audio et vidéo']);

        $data = [
            [$info->id, 'Lenovo ThinkPad E14', 'Intel Core i7, RAM 16 Go', 8500, 25],
            [$info->id, 'Lenovo IdeaPad', 'PC portable étudiant', 5800, 30],
            [$info->id, 'HP Pavilion', 'Portable 15 pouces', 7200, 20],
            [$info->id, 'Dell Latitude', 'Portable professionnel', 8500, 15],
            [$info->id, 'Asus VivoBook', 'Portable polyvalent', 6500, 12],
            [$media->id, 'Écran Samsung', 'Moniteur Full HD', 1600, 30],
            [$media->id, 'Écran LG', 'Moniteur IPS', 2300, 15],
            [$access->id, 'Souris sans fil', 'Souris USB', 149.90, 55],
            [$access->id, 'Clavier mécanique', 'Clavier AZERTY', 450, 40],
            [$media->id, 'Casque Bluetooth', 'Casque stéréo', 399, 35],
            [$media->id, 'Webcam HD', 'Webcam USB 1080p', 350, 22],
            [$info->id, 'Disque SSD 1 To', 'Stockage interne', 850, 40],
            [$access->id, 'Câble HDMI', 'Câble 2 mètres', 79.90, 60],
            [$access->id, 'Hub USB-C', 'Adaptateur 5 ports', 299.90, 30],
            [$info->id, 'Lenovo Legion', 'Portable haute performance', 11900, 10],
            [$media->id, 'Enceinte portable', 'Audio sans fil', 250, 35],
        ];

        $products = [];
        foreach ($data as [$category, $name, $description, $price, $stock]) {
            $products[] = Product::firstOrCreate(['name' => $name], [
                'category_id' => $category, 'description' => $description,
                'price' => $price, 'stock' => $stock,
            ]);
        }

        // Identités fictives avec domaine réservé .test, sans données réelles.
        $clients = [];
        foreach ([['Amal', 'Test'], ['Youssef', 'Test'], ['Salma', 'Test']] as $i => [$first, $last]) {
            $clients[] = Client::firstOrCreate(['email' => 'client'.($i+1).'@example.test'], [
                'first_name' => $first, 'last_name' => $last,
            ]);
        }

        $service = app(OrderService::class);
        foreach ([[$clients[0], $products[7], $products[8]], [$clients[1], $products[5], $products[6]]] as [$client, $a, $b]) {
            if (!Order::where('client_id', $client->id)->exists() && $a->fresh()->stock >= 2 && $b->fresh()->stock >= 1) {
                $service->create(['client_id' => $client->id, 'items' => [
                    ['product_id' => $a->id, 'quantity' => 2],
                    ['product_id' => $b->id, 'quantity' => 1],
                ]]);
            }
        }
    }
}
