<?php

namespace App\Filters;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Filters\FilterInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! session()->get('user_id')) {
            return redirect()->to('/connexion')->with('error', 'Connectez-vous pour continuer.');
        }

        if (session()->get('must_change_password')
            && trim($request->getUri()->getPath(), '/') !== 'changer-mot-de-passe') {
            return redirect()->to('/changer-mot-de-passe')
                ->with('error', 'Vous devez remplacer votre mot de passe provisoire avant de continuer.');
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
