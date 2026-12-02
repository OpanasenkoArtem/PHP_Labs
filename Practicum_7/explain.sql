USE helpdesk;
EXPLAIN SELECT id, subject, priority, status FROM tickets WHERE status = 'open';
CREATE INDEX idx_tickets_status ON tickets (status);
EXPLAIN SELECT id, subject, priority, status FROM tickets WHERE status = 'open';
