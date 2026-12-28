<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('_JEXEC') or die;

use Joomla\CMS\Autoload\ClassLoader;
use Joomla\CMS\Extension\Service\Provider\HelperFactory;
use Joomla\CMS\Extension\Service\Provider\Module;
use Joomla\CMS\Extension\Service\Provider\ModuleDispatcherFactory;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        // CRM Payments ships as a Joomla library extension; its composer
        // autoloader only covers the vendored Omnipay deps, so register the
        // library's own src/ namespace with Joomla's class loader.
        $crmpaymentsSrc = JPATH_LIBRARIES . '/crmpayments/src';
        if (is_dir($crmpaymentsSrc)) {
            ClassLoader::getInstance()->addPrefix('Alliance\\Library\\CrmPayments\\', $crmpaymentsSrc);
        }

        $container->registerServiceProvider(new ModuleDispatcherFactory('\\Alliance\\Module\\CrmfundDonate'));
        $container->registerServiceProvider(new HelperFactory('\\Alliance\\Module\\CrmfundDonate\\Site\\Helper'));
        $container->registerServiceProvider(new Module());
    }
};