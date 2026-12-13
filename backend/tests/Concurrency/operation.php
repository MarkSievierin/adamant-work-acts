<?php

declare(strict_types=1);

/*
 * Runs one operation as a separate process: a request of the engineer without HTTP.
 * Prints "ok", the code of the refusal, or the text of an unexpected error.
 */

use App\Application\Act\ChangeActStatus;
use App\Application\Act\ComposeAct;
use App\Application\Chat\ImportChat;
use App\Application\Extraction\CloseWithoutWork;
use App\Application\Extraction\QueueExtraction;
use App\Application\Volume\AddProposal;
use App\Application\Volume\ChangeConfirmedWork;
use App\Application\Volume\RejectProposal;
use App\Enum\ActStatus;
use App\Extraction\LanguageModel;
use App\Kernel;
use App\Rule\RuleViolation;
use App\Tests\Extraction\WaitingModel;
use BcMath\Number;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

require dirname(__DIR__).'/bootstrap.php';

[, $operation, $id, $lineId] = $_SERVER['argv'];

// Without this the log of SQL queries gets into the output. PHPUnit does the same.
$_SERVER['SHELL_VERBOSITY'] = -1;

// Always the test database, whatever the environment says.
$kernel = new Kernel('test', true);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
$container->set(LanguageModel::class, new WaitingModel($container->get(Connection::class)));

$service = static function (string $class) use ($container): callable {
    $service = $container->get($class);
    assert(is_callable($service));

    return $service;
};

try {
    match ($operation) {
        'compose' => $service(ComposeAct::class)(
            (int) $id,
            new DateTimeImmutable('2026-11-30'),
            new DateTimeImmutable('2026-12-07'),
            [['estimateLineId' => (int) $lineId, 'qty' => new Number(20)]],
        ),
        'import' => $service(ImportChat::class)((int) $id, 'chat.json', (string) file_get_contents(dirname(__DIR__, 2).'/data/povidomlennya.json')),
        'queue' => $service(QueueExtraction::class)((int) $id),
        'work' => (new Application($kernel))->find('app:extraction-worker')->run(new ArrayInput(['--once' => true]), new NullOutput()),
        'add' => $service(AddProposal::class)((int) $id, (int) $lineId, new Number(40)),
        'no-work' => $service(CloseWithoutWork::class)((int) $id),
        'agree' => $service(ChangeActStatus::class)((int) $id, ActStatus::Agreed),
        'cancel' => $service(ChangeActStatus::class)((int) $id, ActStatus::Cancelled),
        'reject' => $service(RejectProposal::class)((int) $id),
        'reduce' => $service(ChangeConfirmedWork::class)((int) $id, null, new Number(10)),
        default => throw new LogicException('Unknown operation '.$operation),
    };
    echo 'ok';
} catch (RuleViolation $violation) {
    echo $violation->rule->value;
} catch (Throwable $error) {
    echo $error::class.': '.$error->getMessage();
}
