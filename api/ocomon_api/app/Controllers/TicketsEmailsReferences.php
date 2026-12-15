<?php

namespace OcomonApi\Controllers;

use OcomonApi\Core\OcomonApi;
use OcomonApi\Models\TicketsEmailReference;

class TicketsEmailsReferences extends OcomonApi
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Registra a referência de email para um ticket, caso não exista
     * 
    * @param array $data
    
    */
    public function create(array $data): bool
    {
        /* Confere os dados do array */
        $data = filter_var_array($data, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $ticket = (isset($data['ticket']) ? (int)$data['ticket'] : "");
        $references_to = (isset($data['references_to']) && !empty($data['references_to']) ? htmlspecialchars($data['references_to'], ENT_QUOTES) : "");
        $started_from = (isset($data['started_from']) && !empty($data['started_from']) ? htmlspecialchars($data['started_from'], ENT_QUOTES) : "");
        $original_subject = (isset($data['original_subject']) && !empty($data['original_subject']) ? htmlspecialchars($data['original_subject'], ENT_QUOTES) : "");

        if (empty($ticket) || empty($references_to)) {
            return false;
        }

        $find = (new TicketsEmailReference())->findByTicket($ticket);
        if ($find) {
            return false;
        }
        
        $ticketEmailReference = new TicketsEmailReference();
        
        $ticketEmailReference->ticket = $ticket;
        $ticketEmailReference->references_to = $references_to;
        $ticketEmailReference->started_from = $started_from;
        $ticketEmailReference->original_subject = $original_subject;

        if ($ticketEmailReference->save()) {
            return true;
        } else {
            return false;
        }

    }
}