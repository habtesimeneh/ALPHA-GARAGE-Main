-- JobService records finance clearance, release, delivery and customer-call events.
-- The original enum predates those workflow steps and truncated inserts.
ALTER TABLE job_updates MODIFY update_type ENUM('status','note','labor','assignment','parts','finance','release','delivery','customer_call') NOT NULL;