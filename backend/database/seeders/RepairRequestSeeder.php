<?php

namespace Database\Seeders;

use App\Models\RepairRequest;
use App\Models\RequestEvent;
use App\Models\User;
use Illuminate\Database\Seeder;

class RepairRequestSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $master1 = User::query()->where('name', 'master1')->firstOrFail();
        $master2 = User::query()->where('name', 'master2')->firstOrFail();

        $items = [
            [
                'client_name' => 'Иван Петров',
                'phone' => '+79990001122',
                'address' => 'ул. Ленина, 10',
                'problem_text' => 'Не включается стиральная машина',
                'status' => 'new',
                'assigned_to' => null,
            ],
            [
                'client_name' => 'Мария Смирнова',
                'phone' => '+79990003344',
                'address' => 'пр. Мира, 22',
                'problem_text' => 'Течет посудомоечная машина',
                'status' => 'assigned',
                'assigned_to' => $master1->id,
            ],
            [
                'client_name' => 'Алексей Орлов',
                'phone' => '+79990005566',
                'address' => 'ул. Гагарина, 7',
                'problem_text' => 'Шумит кондиционер',
                'status' => 'in_progress',
                'assigned_to' => $master2->id,
            ],
            [
                'client_name' => 'Ольга Лебедева',
                'phone' => '+79990007788',
                'address' => 'ул. Пушкина, 45',
                'problem_text' => 'Не работает духовка',
                'status' => 'done',
                'assigned_to' => $master1->id,
            ],
            [
                'client_name' => 'Сергей Ковалев',
                'phone' => '+79990009900',
                'address' => 'ул. Невского, 12',
                'problem_text' => 'Сломан бойлер',
                'status' => 'canceled',
                'assigned_to' => null,
            ],
        ];

        foreach ($items as $item) {
            $request = RepairRequest::query()->create($item);

            RequestEvent::query()->create([
                'request_id' => $request->id,
                'actor_user_id' => $request->assigned_to,
                'event_type' => 'seeded',
                'from_status' => null,
                'to_status' => $request->status,
                'payload' => ['source' => 'RepairRequestSeeder'],
            ]);
        }
    }
}
