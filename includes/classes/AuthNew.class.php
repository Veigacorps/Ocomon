<?php
/*Copyright 2026 Flávio Ribeiro

This file is part of OCOMON.

OCOMON is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation; either version 3 of the License, or
(at your option) any later version.

OCOMON is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with Foobar; if not, write to the Free Software
Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
 */
namespace includes\classes;

class AuthNew
{
    /**
     * @param int $logged Status de login
     * @param int $userLevel Nível numérico do usuário (1, 2, 3...)
     * @param int|null $scriptLevel Nível numérico exigido (opcional)
     * @param string|array|null $requiredRole Papel(is) exigido(s) (opcional)
     * @param string $logic Operador para combinar Nível e Papel: 'OR' ou 'AND'
     * @param int|null $pageModule Módulo (legado)
     */
    public function __construct(
        int $logged, 
        int $userLevel, 
        ?int $scriptLevel = null, 
        null|string|array $requiredRole = null, 
        string $logic = 'OR', 
        ?int $pageModule = null
    ) {
        // 1. Validação de Sessão
        if (!$logged || $logged == 0) {
            $this->redirectLogin();
        }

        // 2. Validação de níveis permitidos de Usuários
        if ($userLevel > 3) {
            $this->deny();
        }

        // 3. Avaliação das Condições
        $hasLevel = ($scriptLevel !== null) ? ($userLevel <= $scriptLevel) : null;
        $hasRole  = ($requiredRole !== null) ? $this->checkRole($requiredRole) : null;

        // 4. Lógica Híbrida
        $authorized = false;

        if ($hasLevel !== null && $hasRole !== null) {
            // Se ambos foram passados, aplica a lógica AND ou OR
            $authorized = ($logic === 'AND') ? ($hasLevel && $hasRole) : ($hasLevel || $hasRole);
        } elseif ($hasLevel !== null) {
            $authorized = $hasLevel;
        } elseif ($hasRole !== null) {
            $authorized = $hasRole;
        } else {
            // Se nenhum critério foi passado, assume-se acesso livre para logados
            $authorized = true;
        }

        // 5. Validação de Módulo (mantendo seu padrão)
        if ($authorized && !empty($pageModule)) {
            if (!in_array($pageModule, explode(',', $_SESSION['s_permissoes']) ?? [])) {
                $authorized = false;
            }
        }

        if (!$authorized) {
            $this->deny();
        }
    }

    private function checkRole(array|string $required) : bool 
    {
        $userRoles = $_SESSION['s_roles'] ?? [];
        if (is_array($required)) {
            // Se passar array, o usuário precisa ter PELO MENOS UM dos papéis
            return !empty(array_intersect($required, $userRoles));
        }
        return in_array($required, $userRoles);
    }

    private function deny() {
        header("Location: ./module_not_allowed.php");
        exit;
    }

    private function redirectLogin() {
        $_SESSION['session_expired'] = 1;
        echo "<script>top.window.location = '../../index.php'</script>";
        exit;
    }
}