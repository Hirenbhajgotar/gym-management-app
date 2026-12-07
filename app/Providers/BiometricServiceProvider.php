<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\Biometrics\HostResolverInterface;
use App\Services\Biometrics\AntiSpoofGuard;
use App\Services\Biometrics\BiometricDataDeletionService;
use App\Services\Biometrics\BiometricTemplatePropagator;
use App\Services\Biometrics\CheckInService;
use App\Services\Biometrics\DnsHostResolver;
use App\Services\Biometrics\DoorControlService;
use App\Services\Biometrics\FraudDetector;
use App\Services\Biometrics\FusionEngine;
use App\Services\Biometrics\MembershipGuard;
use App\Services\Biometrics\OfflineQueueManager;
use App\Services\Biometrics\OfflineSyncService;
use App\Support\Biometrics\BiometricProviderRegistry;
use Illuminate\Support\ServiceProvider;

class BiometricServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(HostResolverInterface::class, DnsHostResolver::class);
        $this->app->singleton(BiometricProviderRegistry::class);
        $this->app->singleton(DoorControlService::class);
        $this->app->singleton(CheckInService::class);
        $this->app->singleton(FusionEngine::class);
        $this->app->singleton(AntiSpoofGuard::class);
        $this->app->singleton(FraudDetector::class);
        $this->app->singleton(MembershipGuard::class);
        $this->app->singleton(OfflineSyncService::class);
        $this->app->singleton(OfflineQueueManager::class);
        $this->app->singleton(BiometricDataDeletionService::class);
        $this->app->singleton(BiometricTemplatePropagator::class);
    }
}
