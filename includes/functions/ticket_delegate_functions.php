<?php

/**
 * Concede acesso de co-autoria a um ticket.
 */
function delegateTicketAccess(\PDO $conn, int $ticketId, int $delegatedTo, int $delegatedBy): bool 
{
    try {
        $sql = "INSERT INTO ticket_delegations (ticket_id, delegated_to, delegated_by) 
                VALUES (:ticket_id, :delegated_to, :delegated_by)";
        $stmt = $conn->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, \PDO::PARAM_INT);
        $stmt->bindValue(':delegated_to', $delegatedTo, \PDO::PARAM_INT);
        $stmt->bindValue(':delegated_by', $delegatedBy, \PDO::PARAM_INT);
        return $stmt->execute();
    } catch (\Exception $e) {
        // Log do erro pode ser implementado aqui
        error_log("Error in delegateTicketAccess: " . $e->getMessage());
        return false;
    }
}

/**
 * Revoga o acesso de co-autoria de um ticket.
 */
function revokeTicketAccess(\PDO $conn, int $ticketId, int $delegatedTo): bool 
{
    try {
        $sql = "DELETE FROM ticket_delegations 
                WHERE ticket_id = :ticket_id AND delegated_to = :delegated_to";
        $stmt = $conn->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, \PDO::PARAM_INT);
        $stmt->bindValue(':delegated_to', $delegatedTo, \PDO::PARAM_INT);
        return $stmt->execute();
    } catch (\Exception $e) {
        error_log("Error in revokeTicketAccess: " . $e->getMessage());
        return false;
    }
}

/**
 * Busca a lista de co-autores atuais de um ticket específico.
 */
function getTicketCoAuthors(\PDO $conn, int $ticketId): array 
{
    try {
        $sql = "SELECT u.user_id, u.nome, u.email, td.created_at 
                FROM ticket_delegations td
                INNER JOIN usuarios u ON td.delegated_to = u.user_id
                WHERE td.ticket_id = :ticket_id
                ORDER BY u.nome ASC";
        $stmt = $conn->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    } catch (\Exception $e) {
        error_log("Error in getTicketCoAuthors: " . $e->getMessage());
        return [];
    }
}

/**
 * Retorna os tickets que um usuário delegou para outras pessoas.
 * Respeita o ONLY_FULL_GROUP_BY incluindo todas as colunas não agregadas no GROUP BY.
 */
function getTicketsDelegatedByUser(\PDO $conn, int $delegatedBy): array 
{
    try {
        $sql = "SELECT t.numero, t.status, COUNT(td.delegated_to) as co_authors_count
                FROM tickets t
                INNER JOIN ticket_delegations td ON t.numero = td.ticket_id
                WHERE td.delegated_by = :delegated_by
                GROUP BY t.numero, t.status
                ORDER BY t.numero DESC";
        $stmt = $conn->prepare($sql);
        $stmt->bindValue(':delegated_by', $delegatedBy, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    } catch (\Exception $e) {
        error_log("Error in getTicketsDelegatedByUser: " . $e->getMessage());
        return [];
    }
}

/**
 * Retorna os tickets em que o usuário foi adicionado como co-autor (delegado a ele).
 */
function getTicketsDelegatedToUser(\PDO $conn, int $delegatedTo, ?array $painel = []): array 
{
    $allowedPainels = [1, 2, 3];
    $painel = array_intersect($allowedPainels, $painel);
    $painel = (empty($painel) ? $allowedPainels : $painel);
    $painelPlaceholders = implode(',', array_fill(0, count($painel), '?'));

    try {
        $sql = "SELECT t.numero, t.status, s.stat_painel, td.created_at as delegated_at
                FROM ocorrencias t 
                INNER JOIN status s ON t.status = s.stat_id
                INNER JOIN ticket_delegations td ON t.numero = td.ticket_id
                WHERE td.delegated_to = ? AND s.stat_painel IN ({$painelPlaceholders})
                ORDER BY td.created_at DESC";
        $stmt = $conn->prepare($sql);
        $params = array_merge([$delegatedTo], $painel);
        $stmt->execute($params);
        
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    } catch (\Exception $e) {
        error_log("Error in getTicketsDelegatedToUser: " . $e->getMessage());
        return [];
    }
}


/**
 * Busca usuários elegíveis para receber delegação (mesma área e departamento, exceto o autor e co-autores atuais).
 */
function getEligibleUsersForDelegation(\PDO $conn, int $ticketId): array 
{

    $ticketData = getTicketData($conn, $ticketId);
    if (empty($ticketData)) {
        error_log("Error in getEligibleUsersForDelegation: Ticket not found");
        return [];
    }
    $originalRequesterId = $ticketData['aberto_por'];

    $requestarData = getUserInfo($conn, $originalRequesterId);
    $departmentId = $requestarData['user_department'];
    $areaId = $requestarData['area_id'];
    
    
    try {
        $sql = "SELECT user_id, nome 
                FROM usuarios 
                WHERE user_department = :department_id 
                  AND `AREA` = :area_id 
                  AND nivel = 3
                  AND user_id != :original_requester_id
                  AND user_id NOT IN (SELECT delegated_to FROM ticket_delegations WHERE ticket_id = :ticket_id)
                ORDER BY nome ASC";
        $stmt = $conn->prepare($sql);
        $stmt->bindValue(':department_id', $departmentId, \PDO::PARAM_INT);
        $stmt->bindValue(':area_id', $areaId, \PDO::PARAM_INT);
        $stmt->bindValue(':original_requester_id', $originalRequesterId, \PDO::PARAM_INT);
        $stmt->bindValue(':ticket_id', $ticketId, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    } catch (\Exception $e) {
        error_log("Error in getEligibleUsersForDelegation: " . $e->getMessage());
        return [];
    }
}



/**
 * isUserElegibleToBeDelegated
 * Retorna se o usuário informado é elegível para receber delegação
 * @param \PDO $conn
 * @param int $userId
 * @param int $ticketId
 * 
 * @return bool
 */
function isUserElegibleToBeDelegated (\PDO $conn, int $userId, int $ticketId): bool 
{

    $eligibleUsers = getEligibleUsersForDelegation($conn, $ticketId);
    foreach ($eligibleUsers as $user) {
        if ($user['user_id'] == $userId) {
            return true;
        }
    }
    return false;
}


/**
 * isUserCoAuthorForTicket
 *  Retorna se o usuário informado é um co-autor para o ticket informado
 * @param \PDO $conn
 * @param int $userId
 * @param int $ticketId
 * 
 * @return bool
 */
function isUserCoAuthorForTicket (\PDO $conn, int $userId, int $ticketId): bool 
{
    $coAuthors = getTicketCoAuthors($conn, $ticketId);
    foreach ($coAuthors as $coAuthor) {
        if ($coAuthor['user_id'] == $userId) {
            return true;
        }
    }
    return false;
}