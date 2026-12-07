<?php
declare(strict_types=1);
namespace App\Tests\Functional\Admin;
final class SondeTest extends AdminWebTestCase
{
    public function testSonde(): void
    {
        $this->connecterAdmin();
        $c = $this->client->request('GET', $this->urlAdmin('admin_familles_new'));
        echo "\n".$this->client->getResponse()->getStatusCode()."\n";
        $f = $this->formulaire($c);
        echo json_encode($f->getPhpValues(), JSON_PRETTY_PRINT);
        echo $f->getUri().' '.$f->getMethod();
    }
}
