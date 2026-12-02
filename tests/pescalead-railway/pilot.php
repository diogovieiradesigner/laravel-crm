<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Webkul\Admin\Http\Resources\PersonResource;
use Webkul\Contact\Models\Person;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function need(bool $ok, string $what): void
{
    if (! $ok) {
        throw new RuntimeException($what);
    }
}
function leads(): array
{
    return DB::table('leads')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
}
function save(string $key, mixed $data): void
{
    file_put_contents('/tmp/'.$key.'.json', json_encode($data, JSON_THROW_ON_ERROR));
}
function load(string $key): array
{
    return json_decode(file_get_contents('/tmp/'.$key.'.json'), true, 32, JSON_THROW_ON_ERROR);
}

$photo = 'https://scontent.cdninstagram.com/synthetic-pilot.jpg';
$mode = $argv[1];
if ($mode === 'seed') {
    DB::table('lead_pipelines')->insert(['id' => 2, 'name' => 'Synthetic pilot', 'rotten_days' => 30]);
    foreach ([21, 22, 23] as $id) {
        DB::table('lead_pipeline_stages')->insert(['id' => $id, 'code' => 'pilot-'.$id, 'name' => 'Pilot '.$id, 'lead_pipeline_id' => 2]);
    }
    DB::table('persons')->insert(['id' => 31, 'name' => '@synthetic_existing', 'unique_id' => '1', 'emails' => '[]', 'user_id' => 1]);
    foreach ([1, 2, 3] as $id) {
        DB::table('leads')->insert(['id' => $id, 'title' => '[PL:'.$id.'] Keep title', 'description' => 'Keep description', 'lead_pipeline_id' => 2, 'lead_pipeline_stage_id' => 20 + $id, 'person_id' => $id === 1 ? 31 : null, 'user_id' => 1, 'updated_at' => '2025-01-01 12:00:00']);
    }
    save('pilot-before', leads());
    $rows = [
        ['lead_id' => 1, 'source_id' => 1, 'handle' => 'synthetic_existing'],
        ['lead_id' => 2, 'source_id' => 2, 'handle' => 'synthetic_new_a', 'photo' => ['handle' => 'synthetic_new_a', 'url' => $photo]],
        ['lead_id' => 3, 'source_id' => 3, 'handle' => 'synthetic_new_b'],
    ];
    save('pilot', $rows);
    $conflict = $rows;
    $conflict[0]['handle'] = 'unrelated_handle';
    save('pilot-conflict', $conflict);
    exit(0);
}

$records = leads();
$before = load('pilot-before');
$actual = DB::table('persons')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
if ($mode === 'check-dry') {
    need($records === $before && count($actual) === 1, 'Dry run wrote records');
} else {
    need(count($actual) === 3 && count($records) === 3, 'Contact or opportunity count changed unexpectedly');
    need($records[0]['person_id'] === 31, 'Original linked contact replaced');
    need(count(array_unique(array_column($records, 'person_id'))) === 3, 'One contact per profile');
    foreach ($records as $i => $row) {
        unset($row['person_id'], $before[$i]['person_id']);
        need($row === $before[$i], 'Opportunity content, stage or timestamps changed');
        $person = Person::findOrFail($records[$i]['person_id']);
        need(empty($person->emails) && empty($person->contact_numbers), 'Invented phone/email');
        $resource = (new PersonResource($person))->toArray(null);
        need($resource['name'] === '@'.load('pilot')[$i]['handle'], 'Wrong card name');
        need($resource['pescalead_instagram_photo'] === ($i === 1 ? $photo : null), 'Wrong card avatar payload');
    }
    if ($mode === 'check-photo-write') {
        auth()->guard('user')->setUser(\Webkul\User\Models\User::findOrFail(1));
        $controller = app(\Webkul\Admin\Http\Controllers\Lead\LeadController::class);
        request()->replace(['pescalead_instagram_photo' => ['handle' => 'wrong_handle', 'url' => $photo]]);
        try {
            $controller->updateAttributes(3);
            throw new RuntimeException('Mismatched photo accepted');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            need($e->getStatusCode() === 422, 'Wrong rejection status');
        }
        request()->replace(['pescalead_instagram_photo' => ['handle' => 'synthetic_new_b', 'url' => $photo]]);
        for ($i = 0; $i < 2; $i++) {
            $result = $controller->updateAttributes(3)->getData(true);
            need($result['person_id'] === $records[2]['person_id'], 'Photo touched another person');
        }
        need(leads() === $records && Person::findOrFail($records[2]['person_id'])->pescalead_instagram_photo === $photo, 'Photo changed the lead or did not persist');
    } elseif ($mode === 'check-first') {
        save('pilot-first', [$records, $actual]);
    } else {
        need([$records, $actual] === load('pilot-first'), 'Second run or conflict changed data');
    }
}
echo "Pilot $mode passed\n";
