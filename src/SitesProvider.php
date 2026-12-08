<?php

namespace Sites;

use Illuminate\Console\Scheduling\Schedule;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Events\Server\OperationCompleted;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;
use Sites\Console\EnforceAliasGate;
use Sites\Services\AliasGate;
use Sites\Services\GatedServerPower;
use Sites\Services\SiteHelper;

class SitesProvider extends ExtensionProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        // routes/client.php -> /api/client/extensions/sites, routes/admin.php -> /api/admin/extensions/sites,
        // routes/server.php -> /api/client/servers/{server}/extensions/sites
        $this->registerApiRoutes();

        $this->registerPermissions('Сайт: домен и сертификат (серверы с тегом WebSite).', [
            'domain' => 'Указывать домен, загружать сертификат и переключать HTTP/HTTPS.',
        ]);

        // Непроверенное имя аллокации: API отклоняет start/restart, а запуск из консоли (websocket) гасит команда раз в минуту.
        $this->wrapAction(SendsServerPower::class, fn (SendsServerPower $inner) => new GatedServerPower($inner, $this->app->make(AliasGate::class)));
        $this->registerCommands([EnforceAliasGate::class]);
        $this->registerSchedule(fn (Schedule $schedule) => $schedule->command('sites:enforce-aliases')->everyMinute()->withoutOverlapping());

        // Сервер удалён — снимаем его nginx-прокси (строка домена удаляется каскадом).
        $this->listenToServerOperations(function (OperationCompleted $event) {
            if ($event->operation === 'delete' && $event->successful) {
                rescue(fn () => $this->app->make(SiteHelper::class)->call('proxy-remove', ['key' => $event->serverUuid]), report: false);
            }
        });

        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            ExtensionSettingDefinition::make('helper_instance', 'text', 'test', ['required', 'string', 'regex:/^[a-z][a-z0-9-]{0,15}$/'])
                ->label('Инстанс sites-helper')
                ->help('Имя конфига /etc/sites-helper/<инстанс>.json на хосте: test — тестовый (127.0.0.1:8092, без SSL), live — боевой.'),
            ExtensionSettingDefinition::make('extra_ips', 'text', '', ['nullable', 'string', 'max:500', 'regex:/^[0-9., ]*$/'])
                ->label('Дополнительные допустимые IP')
                ->help('Через запятую. Домен или имя аллокации, указывающие на эти IP (например, на прокси перед нодой), тоже проходят проверку.'),
            ExtensionSettingDefinition::make('local_ip', 'text', '172.25.0.1', ['required', 'ip', 'regex:/^(10|172|192)\\./'])
                ->label('Локальный IP ноды')
                ->help('Приватный адрес (шлюз сети pterodactyl_nw), на котором кнопка «Получить локальный порт» создаёт аллокации. Снаружи недоступен — только через nginx.'),
            ExtensionSettingDefinition::make('local_ports', 'text', '40000-40999', ['required', 'string', 'regex:/^\\d{4,5}-\\d{4,5}$/'])
                ->label('Диапазон локальных портов')
                ->help('Например 40000-40999. Порты не должны быть заняты другими службами хоста.'),
            ExtensionSettingDefinition::make('local_default_limit', 'number', 1, ['required', 'integer', 'min:0', 'max:100'])
                ->label('Локальных портов на сервер по умолчанию')
                ->help('Сколько локальных портов сервер с тегом WebSite может получить сам. Для отдельного сервера меняется на его вкладке «Сайты» в админке; 0 — запрещено.'),
        ]));
    }
}
