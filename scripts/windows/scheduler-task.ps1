<#
.SYNOPSIS
    Registra (o quita) la tarea de Windows que ejecuta el programador de Laravel cada minuto.
    Los respaldos se activan además con BACKUP_ENABLED=true en .env.
.EXAMPLE
    .\scripts\windows\scheduler-task.ps1 -Action install
    .\scripts\windows\scheduler-task.ps1 -Action remove
#>
param([Parameter(Mandatory)][ValidateSet('install', 'remove', 'status')][string]$Action, [string]$Root = (Join-Path $env:USERPROFILE 'devtools'))
$ErrorActionPreference = 'Stop'
$name = 'BusinessSuiteScheduler'
$repo = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
switch ($Action) {
    'install' {
        $run = New-ScheduledTaskAction -Execute (Join-Path $Root 'php\php.exe') -Argument 'artisan schedule:run' -WorkingDirectory $repo
        $when = New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 1)
        Register-ScheduledTask -TaskName $name -Action $run -Trigger $when -Settings (New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -StartWhenAvailable) | Out-Null
        Write-Host "Tarea $name registrada. MySQL debe estar en ejecución."
    }
    'remove' { Unregister-ScheduledTask -TaskName $name -Confirm:$false; Write-Host 'Tarea eliminada.' }
    'status' { Get-ScheduledTask -TaskName $name | Get-ScheduledTaskInfo }
}