<?php

/*
| Module boundaries (app/Modules/README.md). Approved in M0 Phase C, tightened in Phase E.
|
| Each module may only use the modules listed for it. Dependencies flow one way and
| there are no cycles. Change this table only together with the README.
*/
const MODULE_DEPENDENCIES = [
    'Identity' => [],
    'Quizzes' => ['Identity'],
    'Progress' => ['Identity', 'Quizzes'],
    'Gameplay' => ['Identity', 'Quizzes', 'Progress'],
    'Voting' => ['Identity', 'Quizzes'],
    'Discovery' => ['Identity', 'Quizzes', 'Progress', 'Voting'],
    'Analytics' => ['Identity', 'Quizzes', 'Gameplay'],
];

// The only parts of a module that other modules may use.
const MODULE_PUBLIC_NAMESPACES = ['Models', 'Enums', 'Actions'];

// Arch tests run without booting Laravel, so no app_path() here.
const MODULES_PATH = __DIR__.'/../../app/Modules';

/**
 * Every sub-namespace of a module except the public ones: Http and Policies always,
 * plus any other folder the module adds later (Services, Support, Events, ...).
 *
 * @return list<string>
 */
function privateModuleNamespaces(string $module): array
{
    $folders = array_map('basename', glob(MODULES_PATH."/{$module}/*", GLOB_ONLYDIR) ?: []);
    $private = array_diff(array_unique([...$folders, 'Http', 'Policies']), MODULE_PUBLIC_NAMESPACES);

    return array_values(array_map(fn (string $ns) => "App\\Modules\\{$module}\\{$ns}", $private));
}

foreach (MODULE_DEPENDENCIES as $module => $allowed) {
    $forbidden = array_values(array_diff(array_keys(MODULE_DEPENDENCIES), [$module], $allowed));

    if ($forbidden !== []) {
        arch("{$module} depends only on: ".($allowed === [] ? 'nothing' : implode(', ', $allowed)))
            ->expect("App\\Modules\\{$module}")
            ->not->toUse(array_map(fn (string $m) => "App\\Modules\\{$m}", $forbidden));
    }

    // Other modules may use only Models, Enums and Actions (an allow-list).
    arch("{$module}: everything except Models, Enums and Actions is private to the module")
        ->expect(privateModuleNamespaces($module))
        ->toOnlyBeUsedIn("App\\Modules\\{$module}");
}

// routes.php files have no namespace, so the class-based rules above don't see them.
// A module's routes may only reference that module's own classes.
it('keeps every module routes.php within its own module', function (string $module) {
    $routes = (string) file_get_contents(MODULES_PATH."/{$module}/routes.php");
    preg_match_all('/App\\\\Modules\\\\(\w+)\\\\/', $routes, $matches);

    expect(array_values(array_unique(array_diff($matches[1], [$module]))))->toBe([]);
})->with(array_keys(MODULE_DEPENDENCIES));

arch()->preset()->php();
arch()->preset()->security();
