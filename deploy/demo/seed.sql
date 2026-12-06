USE hygears_demo_db;

-- Synthetic demo identities only. These records are not real people.
INSERT INTO person (student_id, first_name, last_name, contact_number)
VALUES
  ('2099-00001-ZZ-1', 'Demo', 'Officer', '0000000000'),
  ('2099-00002-ZZ-2', 'Demo', 'Member', '0000000000');

INSERT INTO member (person_id, role_id, email, is_active, joined_on)
SELECT p.person_id, r.role_id, 'officer@example.invalid', 1, CURDATE()
FROM person p JOIN role r ON r.name = 'President' AND r.can_approve = 1
WHERE p.student_id = '2099-00001-ZZ-1';

INSERT INTO member (person_id, role_id, email, is_active, joined_on)
SELECT p.person_id, r.role_id, 'member@example.invalid', 1, CURDATE()
FROM person p JOIN role r ON r.name = 'Member'
WHERE p.student_id = '2099-00002-ZZ-2';

-- Synthetic stock allows the reservation workflow to be exercised.
INSERT INTO item (category_id, name, item_type, quantity_total, reorder_level, description, image_path, is_active)
SELECT category_id, 'Demo soldering station', 'tool', 2, NULL,
       'Synthetic inventory item for the temporary demo.', 'assets/img/tools/soldering.svg', 1
FROM category WHERE name = 'Electronics';

INSERT INTO item (category_id, name, item_type, quantity_total, reorder_level, description, image_path, is_active)
SELECT category_id, 'Demo solder wire', 'consumable', 10, 3,
       'Synthetic consumable stock for the temporary demo.', 'assets/img/tools/soldering.svg', 1
FROM category WHERE name = 'Soldering consumables';

-- Synthetic pending application lets an officer exercise review screens.
INSERT INTO application (
  student_id, full_name, applicant_first_name, applicant_last_name,
  email, course, year_section, preferred_committee, reason, recruitment_cycle
) VALUES (
  '2099-00003-ZZ-3', 'Demo Applicant', 'Demo', 'Applicant',
  'applicant@example.invalid', 'Demo Course', 'Demo Section',
  'Innovation and Research',
  'Synthetic application record for a temporary demo. This does not represent a real applicant.',
  'DEMO-ONLY-DO-NOT-USE'
);
