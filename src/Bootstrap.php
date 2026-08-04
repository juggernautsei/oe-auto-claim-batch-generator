<?php

/**
 * Module bootstrap: menu registration for manual claim batching.
 *
 * @package   OpenEMR
 * @author    Sherwin Gaddis <sherwingaddis@gmail.com>
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GNU General Public License 3
 */

namespace Juggernaut\Module\ClaimBatcher;

use OpenEMR\Menu\MenuEvent;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class Bootstrap
{
    /**
     * @var EventDispatcherInterface
     */
    private $eventDispatcher;

    public function __construct(EventDispatcher $dispatcher)
    {
        $this->eventDispatcher = $dispatcher;
    }

    public function subscribeToEvents(): void
    {
        $this->eventDispatcher->addListener(MenuEvent::MENU_UPDATE, [$this, 'addCustomModuleMenuItem']);
    }

    public function addCustomModuleMenuItem(MenuEvent $event): MenuEvent
    {
        $menu = $event->getMenu();

        $menuItem = new \stdClass();
        $menuItem->requirement = 0;
        $menuItem->target = 'rep';
        $menuItem->menu_id = 'claim_batch0';
        $menuItem->label = xlt('Auto Claim Batch');
        $menuItem->url = '/interface/modules/custom_modules/oe-auto-claim-batch-generator/public/callProcess.php';
        $menuItem->children = [];
        $menuItem->acl_req = ['acct', 'rep_a'];
        $menuItem->global_req = [];

        foreach ($menu as $item) {
            if (($item->menu_id ?? '') === 'repimg') {
                $item->children[] = $menuItem;
                break;
            }
        }

        $event->setMenu($menu);

        return $event;
    }
}
