<?php

declare(strict_types=1);

namespace App\Command;

use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use App\Utils\Env;
use flight\commands\AbstractBaseCommand;
use InvalidArgumentException;

/**
 * Assign an account role during local setup.
 *
 * Usage: php runway user-role email@example.test administrateur
 */
class SetUserRoleCommand extends AbstractBaseCommand
{
    /**
     * @param array<string,mixed> $config
     */
    public function __construct(array $config)
    {
        parent::__construct('user-role', 'Assign an account role', $config);
        $this->addArgument('email', self::REQUIRED, 'Registered account email');
        $this->addArgument('role', self::REQUIRED, 'utilisateur, gestionnaire or administrateur');
    }

    public function execute(): void
    {
        $io = $this->io();
        $arguments = array_values($this->args());
        $email = strtolower(trim((string) ($arguments[0] ?? '')));
        $role = (string) ($arguments[1] ?? '');
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || !in_array($role, ['utilisateur', 'gestionnaire', 'administrateur'], true)) {
            $io->error(
                'Usage: php runway user-role email@example.test utilisateur|gestionnaire|administrateur',
                true
            );
            return;
        }

        $root = getcwd();
        if ($root === false) {
            $io->error('Unable to determine project root.', true);
            return;
        }
        Env::load($root . DIRECTORY_SEPARATOR . '.env');
        $configFile = $root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'config'
            . DIRECTORY_SEPARATOR . 'config.php';
        if (!is_file($configFile)) {
            $io->error('app/config/config.php not found. Copy config_sample.php first.', true);
            return;
        }
        $fileConfig = require $configFile;
        if (!is_array($fileConfig)) {
            $io->error('config.php must return an array.', true);
            return;
        }
        $config = new Config(Config::mergeEnv($fileConfig, $_ENV));
        $db = DatabaseFactory::create($config);
        $statement = $db->prepare('SELECT id, is_active FROM users WHERE email = ?');
        if ($statement === false) {
            throw new \RuntimeException('Unable to prepare user lookup.');
        }
        $statement->execute([$email]);
        $user = $statement->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($user)) {
            $io->error('No account matches that email address.', true);
            return;
        }

        try {
            $auth = new AuthService($db);
            $auth->updateUserRole((int) $user['id'], $role, (int) $user['is_active'] === 1);
        } catch (InvalidArgumentException $e) {
            $io->error($e->getMessage(), true);
            return;
        }

        $io->ok('Role assigned to ' . $email . ': ' . $role, true);
    }
}
