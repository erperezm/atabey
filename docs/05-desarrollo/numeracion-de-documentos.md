# Document numbering

Purchases, invoices and payments get a sequential number per project and type, with no gaps and no duplicates (ATB-0.12). The code is in `backend/app/Numbering`.

## How to use it

Reserve the number inside the same database transaction that saves the document:

```php
DB::transaction(function () use ($project, $data, DocumentNumbering $numbering) {
    $number = $numbering->next($project, DocumentType::Invoice);

    Invoice::create([...$data, 'number' => $number]);
});

DocumentType::Invoice->reference($number); // "INV-000001"
```

- Numbers start at 1 for every project and type, and grow by 1.
- If the transaction fails, the counter rolls back with it and the number is handed out again, so a failed save leaves no gap.
- Called outside a transaction, `next()` opens its own. That is safe against duplicates but cannot undo the number if the document fails to save afterwards, so always call it inside the document's transaction.
- Store the number in a column of the document and add a unique index on `(project_id, number)`. The counter is the source; the index is the safety net.

## How it avoids duplicates

The counter lives in the table `document_sequences`, one row per project and type. `next()` reads that row with `SELECT ... FOR UPDATE`, so a second request waits until the first one commits or rolls back. The first time a type is used the row does not exist yet: it is created with `INSERT IGNORE` and then locked like any other. The steady state never takes that path, which avoids the deadlock two simultaneous inserts could cause.

A feature test opens two real database connections and checks that the second one has to wait for the first.

## Adding a document type

Add a case to `DocumentType` with its prefix. No migration is needed.

## Not covered here

Fiscal numbers (e-CF / NCF) are assigned by the fiscal provider and follow their own rules (ADR 0016). This sequence is Atabey's internal number.
