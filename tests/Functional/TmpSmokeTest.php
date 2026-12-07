<?php
declare(strict_types=1);
namespace App\Tests\Functional;
use App\Factory\InstrumentFactory;
use App\Factory\InstrumentFamilyFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;
final class TmpSmokeTest extends WebTestCase
{
    use Factories; use ResetDatabase;
    public function testSmoke(): void
    {
        $c = static::createClient();
        $c->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
        $i = InstrumentFactory::createOne();
        $f = $i->getFamily();
        foreach (['/admin','/admin/familles','/admin/familles/new','/admin/familles/'.$f->getSlug(),'/admin/familles/'.$f->getSlug().'/edit','/admin/instruments','/admin/instruments/new','/admin/instruments/'.$i->getSlug(),'/admin/instruments/'.$i->getSlug().'/edit','/admin/menus','/admin/menus/new','/admin/entrees-de-menu','/admin/entrees-de-menu/new'] as $u) {
            $c->request('GET', $u);
            fwrite(STDERR, $u.' '.$c->getResponse()->getStatusCode()."\n"); if (500===$c->getResponse()->getStatusCode()) { fwrite(STDERR, substr(strip_tags((string) $c->getResponse()->getContent()),0,600)."\n"); }
        }
        $crawler = $c->request('GET', '/admin/familles/'.$f->getSlug());
        fwrite(STDERR, 'slug-edit: '.substr_count($c->request('GET','/admin/familles/'.$f->getSlug().'/edit')->html(), 'name="InstrumentFamily[slug]"')."\n");
        $crawler = $c->request('GET', '/admin/familles');
        $form = $crawler->filter('form[action*="delete"]');
        fwrite(STDERR, 'delete forms: '.$form->count()."\n");
        $this->assertTrue(true);
    }
}
