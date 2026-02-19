<?php

namespace Tests\Feature;

use App\Models\RepairRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepairRequestFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatcher_can_create_request_with_new_status(): void
    {
        $dispatcher = User::factory()->create([
            'name' => 'dispatcher_test',
            'role' => 'dispatcher',
            'email' => 'dispatcher_test@example.com',
        ]);

        $response = $this->withHeaders($this->authHeaders($dispatcher))
            ->postJson('/api/requests', [
                'clientName' => 'Ivan',
                'phone' => '+79990000000',
                'address' => 'Lenina 1',
                'problemText' => 'No power',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'new');
    }

    public function test_dispatcher_can_assign_master_and_request_becomes_assigned(): void
    {
        $dispatcher = User::factory()->create([
            'name' => 'dispatcher_assign',
            'role' => 'dispatcher',
            'email' => 'dispatcher_assign@example.com',
        ]);
        $master = User::factory()->create([
            'name' => 'master_assign',
            'role' => 'master',
            'email' => 'master_assign@example.com',
        ]);
        $requestModel = RepairRequest::query()->create([
            'client_name' => 'Client',
            'phone' => '+79990001111',
            'address' => 'Street 10',
            'problem_text' => 'Problem',
            'status' => 'new',
        ]);

        $response = $this->withHeaders($this->authHeaders($dispatcher))
            ->patchJson("/api/requests/{$requestModel->id}/assign", [
                'assignedTo' => $master->id,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.status', 'assigned')
            ->assertJsonPath('data.assigned_to', $master->id);
    }

    public function test_master_can_take_only_assigned_request(): void
    {
        $master = User::factory()->create([
            'name' => 'master_take',
            'role' => 'master',
            'email' => 'master_take@example.com',
        ]);
        $requestModel = RepairRequest::query()->create([
            'client_name' => 'Client',
            'phone' => '+79990002222',
            'address' => 'Street 20',
            'problem_text' => 'Problem',
            'status' => 'assigned',
            'assigned_to' => $master->id,
        ]);

        $okResponse = $this->withHeaders($this->authHeaders($master))
            ->patchJson("/api/requests/{$requestModel->id}/take");
        $okResponse->assertOk()->assertJsonPath('data.status', 'in_progress');

        $conflictResponse = $this->withHeaders($this->authHeaders($master))
            ->patchJson("/api/requests/{$requestModel->id}/take");
        $conflictResponse->assertStatus(409)
            ->assertJsonPath('code', 'REQUEST_ALREADY_TAKEN');
    }

    public function test_take_returns_conflict_for_second_competing_request(): void
    {
        $master = User::factory()->create([
            'name' => 'master_race',
            'role' => 'master',
            'email' => 'master_race@example.com',
        ]);
        $requestModel = RepairRequest::query()->create([
            'client_name' => 'Client',
            'phone' => '+79990003333',
            'address' => 'Street 30',
            'problem_text' => 'Problem',
            'status' => 'assigned',
            'assigned_to' => $master->id,
        ]);

        $responses = [
            $this->withHeaders($this->authHeaders($master))
                ->patchJson("/api/requests/{$requestModel->id}/take"),
            $this->withHeaders($this->authHeaders($master))
                ->patchJson("/api/requests/{$requestModel->id}/take"),
        ];

        $statuses = collect($responses)->map->status()->sort()->values()->all();

        $this->assertSame([200, 409], $statuses);
    }

    public function test_requests_index_returns_pagination_meta(): void
    {
        $dispatcher = User::factory()->create([
            'name' => 'dispatcher_pagination',
            'role' => 'dispatcher',
            'email' => 'dispatcher_pagination@example.com',
        ]);

        RepairRequest::query()->create([
            'client_name' => 'Client A',
            'phone' => '+79990004444',
            'address' => 'Street 40',
            'problem_text' => 'Problem A',
            'status' => 'new',
        ]);
        RepairRequest::query()->create([
            'client_name' => 'Client B',
            'phone' => '+79990005555',
            'address' => 'Street 50',
            'problem_text' => 'Problem B',
            'status' => 'assigned',
        ]);

        $response = $this->withHeaders($this->authHeaders($dispatcher))
            ->getJson('/api/requests?page=1&perPage=1&sortBy=id&sortDir=asc');

        $response->assertOk()
            ->assertJsonPath('meta.currentPage', 1)
            ->assertJsonPath('meta.perPage', 1)
            ->assertJsonPath('meta.sortBy', 'id')
            ->assertJsonPath('meta.sortDir', 'asc');
    }

    private function authHeaders(User $user): array
    {
        $token = auth('api')->login($user);

        return [
            'Authorization' => "Bearer {$token}",
            'Accept' => 'application/json',
        ];
    }
}
