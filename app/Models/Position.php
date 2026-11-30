<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What one of our people does in the company: a list the workspace keeps itself.
 * The description is for the model. A position gives no access to the panel (that is the role
 * of the login); the only rule it carries is whether tickets may be given to such a person.
 */
class Position extends Model
{
    public const int DESCRIPTION_LENGTH = 4000;

    /**
     * The positions a workspace starts with (named by the owner on 2026-11-30).
     *
     * Each description is a sample of how a position is explained to the model: four short parts.
     *
     * @var list<array{name: string, takes_tickets: bool, description: string}>
     */
    public const array DEFAULTS = [
        ['name' => 'Head of service', 'takes_tickets' => true, 'description' => "What they answer for:\nLeads the service desk. Answers for every client getting an answer in time and for the quality of the work of the operators.\n\nWhat they are asked about and what tasks go to them:\nTickets that nobody has taken, tickets that wait too long, complaints of clients, difficult technical cases, questions about who should do what. Gives tickets to operators and checks that they are closed.\n\nWhat is not their work and who does it:\nInvoices and payments go to the Accountant. Orders to suppliers go to the Import manager. Bringing equipment to a client goes to Delivery.\n\nWhat they decide themselves and what they pass on:\nDecides who takes a ticket, in what order tickets are solved, and whether an engineer visits the client. Passes to Management: price questions, conflicts with a client, anything that needs money or a change of the service terms."],
        ['name' => 'Operator', 'takes_tickets' => true, 'description' => "What they answer for:\nWorks with the tickets of clients from the first message to the confirmed solution.\n\nWhat they are asked about and what tasks go to them:\nDevices that do not work (scales, scanners, cash registers, printers), software errors, settings, remote connection by AnyDesk, how-to questions. Answers in the chat of the client, finds the cause, solves it remotely or arranges a visit, and closes the ticket when the client confirms.\n\nWhat is not their work and who does it:\nInvoices and payments go to the Accountant. A device that must be brought or taken away goes to Delivery. Buying new equipment or spare parts goes to the Head of service.\n\nWhat they decide themselves and what they pass on:\nDecides how to solve a technical problem and when to ask the client for details. Passes to the Head of service: a problem not solved in a working day, a complaint, a request outside the service terms, a visit to the client."],
        ['name' => 'Accountant', 'takes_tickets' => false, 'description' => "What they answer for:\nInvoices, payments and reconciliation with clients and suppliers.\n\nWhat they are asked about and what tasks go to them:\nWhether a payment has arrived, a copy of an invoice or a contract, a reconciliation statement, screenshots of payments sent by clients, debts.\n\nWhat is not their work and who does it:\nTechnical problems go to an Operator. Prices and discounts are decided by Management. Delivery dates go to Delivery.\n\nWhat they decide themselves and what they pass on:\nConfirms that a payment is received and issues documents. Passes to Management: a discount, a delay of payment, a disputed amount."],
        ['name' => 'Import manager', 'takes_tickets' => false, 'description' => "What they answer for:\nOrdering goods and spare parts from suppliers abroad and bringing them to our warehouse.\n\nWhat they are asked about and what tasks go to them:\nWhat is ordered and when it arrives, the state of a shipment and customs, availability of a model or a spare part at the supplier, warranty returns to the supplier. Works in the chats with suppliers.\n\nWhat is not their work and who does it:\nSelling to clients and prices for clients are decided by Management. Bringing goods from the warehouse to a client goes to Delivery. Repairs go to an Operator.\n\nWhat they decide themselves and what they pass on:\nDecides how and when to place an order that is already approved. Passes to Management: a new supplier, a change of price or quantity, a delay that affects a client."],
        ['name' => 'Delivery', 'takes_tickets' => false, 'description' => "What they answer for:\nBringing equipment to clients and taking devices back for repair.\n\nWhat they are asked about and what tasks go to them:\nWhat must be delivered, to which shop and when; picking up a device for repair; confirming what was delivered and who received it.\n\nWhat is not their work and who does it:\nInstalling and setting up a device goes to an Operator. Invoices and delivery documents are prepared by the Accountant.\n\nWhat they decide themselves and what they pass on:\nDecides the route and the time of delivery inside the agreed day. Passes to the Head of service: a client who is not on site, a damaged device, a delivery that cannot be made on the agreed day."],
        ['name' => 'Management', 'takes_tickets' => false, 'description' => "What they answer for:\nOwners and directors of the company. They set the priorities and the terms we work on.\n\nWhat they are asked about and what tasks go to them:\nPrices, discounts and service terms, conflicts with clients, hiring, anything that needs money. They may give a task to anyone.\n\nWhat is not their work and who does it:\nSolving tickets is the work of the Operators and the Head of service; Management is not asked to do it.\n\nWhat they decide themselves and what they pass on:\nDecides everything that the other positions pass up. Tasks from Management are done first."],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['takes_tickets' => 'boolean', 'is_active' => 'boolean', 'proposal_at' => 'datetime'];
    }

    /**
     * A workspace with no positions at all gets the starting list.
     */
    public static function ensureDefaults(int $workspaceId): void
    {
        if (self::where('workspace_id', $workspaceId)->exists()) {
            return;
        }

        foreach (self::DEFAULTS as $position) {
            self::create($position + ['workspace_id' => $workspaceId]);
        }
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }
}
