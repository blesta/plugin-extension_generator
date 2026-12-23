<?php
/**
 * Extension Generator plugin handler
 *
 * @package blesta
 * @subpackage plugins.extensiongenerator
 * @copyright Copyright (c) 2020, Phillips Data, Inc.
 * @license http://www.blesta.com/license/ The Blesta License Agreement
 * @link http://www.blesta.com/ Blesta
 */
class ExtensionGeneratorPlugin extends Plugin
{
    public function __construct()
    {
        // Load components required by this plugin
        Loader::loadComponents($this, ['Input', 'Record']);

        Language::loadLang('extension_generator_plugin', null, dirname(__FILE__) . DS . 'language' . DS);
        $this->loadConfig(dirname(__FILE__) . DS . 'config.json');
    }

    /**
     * Performs any necessary bootstraping actions
     *
     * @param int $plugin_id The ID of the plugin being installed
     */
    public function install($plugin_id)
    {
        try {
            // extension_generator_extensions
            $this->Record->
                setField('id', ['type' => 'int', 'size' => 10, 'unsigned' => true, 'auto_increment' => true])->
                setField('company_id', ['type' => 'int', 'size' => 10, 'unsigned' => true])->
                setField('name', ['type' => 'varchar', 'size' => 128])->
                setField(
                    'type',
                    ['type' => 'enum', 'size' => "'module','plugin','merchant','nonmerchant'", 'default' => 'module']
                )->
                setField('form_type', ['type' => 'enum', 'size' => "'basic','advanced'", 'default' => 'basic'])->
                setField('code_examples', ['type' => 'tinyint', 'size' => 1, 'default' => 0])->
                setField('data', ['type' => 'text', 'is_null' => true, 'default' => null])->
                setField('date_updated', ['type' => 'datetime'])->
                setKey(['id'], 'primary')->
                setKey(['company_id'], 'index')->
                create('extension_generator_extensions', true);

            // Set the uploads directory
            Loader::loadComponents($this, ['SettingsCollection', 'Upload']);
            $temp = $this->SettingsCollection->fetchSetting(null, Configure::get('Blesta.company_id'), 'uploads_dir');
            $upload_path = $temp['value'] . Configure::get('Blesta.company_id') . DS . 'extension_generator' . DS;
            // Create the upload path if it doesn't already exist
            $this->Upload->createUploadPath($upload_path, 0777);
        } catch (Exception $e) {
            // Error adding... no permission?
            $this->Input->setErrors(['db' => ['create' => $e->getMessage()]]);
            return;
        }
    }

    /**
     * Performs any necessary cleanup actions
     *
     * @param int $plugin_id The ID of the plugin being uninstalled
     * @param bool $last_instance True if $plugin_id is the last instance across
     *  all companies for this plugin, false otherwise
     */
    public function uninstall($plugin_id, $last_instance)
    {
        if ($last_instance) {
            try {
                $this->Record->drop('extension_generator_extensions');
            } catch (Exception $e) {
                // Error dropping... no permission?
                $this->Input->setErrors(['db' => ['create' => $e->getMessage()]]);
                return;
            }
        }
    }

    /**
     * Performs migration of data from $current_version (the current installed version)
     * to the given file set version
     *
     * @param string $current_version The current installed version of this plugin
     * @param int $plugin_id The ID of the plugin being upgraded
     */
    public function upgrade($current_version, $plugin_id)
    {
        // Upgrade if possible
        if (version_compare($this->getVersion(), $current_version, '>')) {
            // Handle the upgrade, set errors using $this->Input->setErrors() if any errors encountered
            if (version_compare($current_version, '1.1.0', '<')) {
                $this->Record->query(
                    "ALTER TABLE `extension_generator_extensions` CHANGE `type` `type`
                    ENUM('module', 'plugin', 'merchant', 'nonmerchant') NOT NULL DEFAULT 'module'"
                );
            }

            if (version_compare($current_version, '2.1.3', '<')) {
                $this->grantPermissions([
                    'extension_generator.admin_main',
                    'extension_generator.admin_module',
                    'extension_generator.admin_plugin',
                    'extension_generator.admin_merchant',
                    'extension_generator.admin_nonmerchant'
                ]);
            }
        }
    }

    /**
     * Grants the given new permissions to every staff group of the companies the plugin is installed under,
     * since those groups could access the controllers before the permissions existed. Groups that already
     * have an access rule for a permission are left as is
     *
     * @param array $aliases The ACO aliases of the permissions to grant
     */
    private function grantPermissions(array $aliases)
    {
        Loader::loadComponents($this, ['Acl']);

        $staff_groups = $this->Record->select(['staff_groups.id'])
            ->from('staff_groups')
            ->innerJoin('plugins', 'plugins.company_id', '=', 'staff_groups.company_id', false)
            ->where('plugins.dir', '=', 'extension_generator')
            ->group('staff_groups.id')
            ->fetchAll();

        foreach ($staff_groups as $staff_group) {
            $aro = 'staff_group_' . $staff_group->id;

            foreach ($this->getPermissions() as $permission) {
                $alias = $permission['alias'];

                if (in_array($alias, $aliases) && !$this->Acl->getAccessList($aro, $alias)) {
                    $this->Acl->allow($aro, $alias, $permission['action']);
                }
            }
        }
    }

    /**
     * Returns all actions to be configured for this widget (invoked after install()
     * or upgrade(), overwrites all existing actions)
     *
     * @return array A numerically indexed array containing:
     *  - action The action to register for
     *  - uri The URI to be invoked for the given action
     *  - name The name to represent the action
     *  - options An array of options (optional)
     */
    public function getActions()
    {
        return [
            [
                'action' => 'nav_secondary_staff',
                'uri' => 'plugin/extension_generator/admin_main/',
                'name' => 'ExtensionGeneratorPlugin.nav_secondary_staff.admin_main',
                'options' => ['parent' => 'tools/']
            ]
        ];
    }

    /**
     * Returns all permissions to be configured for this plugin (invoked after install(), upgrade(),
     *  and uninstall(), overwrites all existing permissions)
     *
     * @return array A numerically indexed array containing:
     *
     *  - group_alias The alias of the permission group this permission belongs to
     *  - name The name of this permission
     *  - alias The ACO alias for this permission (i.e. the Class name to apply to)
     *  - action The action this ACO may control (i.e. the Method name of the alias to control access for)
     */
    public function getPermissions()
    {
        return [
            [
                'group_alias' => 'admin_tools',
                'name' => Language::_('ExtensionGeneratorPlugin.permission.admin_main', true),
                'alias' => 'extension_generator.admin_main',
                'action' => '*'
            ],
            [
                'group_alias' => 'admin_tools',
                'name' => Language::_('ExtensionGeneratorPlugin.permission.admin_module', true),
                'alias' => 'extension_generator.admin_module',
                'action' => '*'
            ],
            [
                'group_alias' => 'admin_tools',
                'name' => Language::_('ExtensionGeneratorPlugin.permission.admin_plugin', true),
                'alias' => 'extension_generator.admin_plugin',
                'action' => '*'
            ],
            [
                'group_alias' => 'admin_tools',
                'name' => Language::_('ExtensionGeneratorPlugin.permission.admin_merchant', true),
                'alias' => 'extension_generator.admin_merchant',
                'action' => '*'
            ],
            [
                'group_alias' => 'admin_tools',
                'name' => Language::_('ExtensionGeneratorPlugin.permission.admin_nonmerchant', true),
                'alias' => 'extension_generator.admin_nonmerchant',
                'action' => '*'
            ]
        ];
    }
}
