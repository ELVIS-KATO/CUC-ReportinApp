<?php

/*
 * One side of the reference race (L112, tests/Feature/Forms/ReferenceSequenceTest.php): boots the
 * app against the database named in the environment and takes <count> numbers of the sequence of
 * <conference id> and <year>, printing them as JSON. Two of these run at the same time.
 */

use App\Services\ReferenceSequence;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $conferenceId, $year, $count] = $argv;
$numbers = [];
for ($i = 0; $i < (int) $count; $i++) {
    $numbers[] = ReferenceSequence::next((int) $conferenceId, (int) $year);
    usleep(random_int(0, 3000));
}
echo json_encode($numbers);
