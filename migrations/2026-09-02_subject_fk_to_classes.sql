-- Point subject and class_material at the live classes table
--
-- `classes_withourBookSet` is a near-duplicate of `classes` left over from an earlier
-- schema — 45 rows against 46, sharing 44 ids. Six tables reference `classes`; two of
-- them, `subject` and `class_material`, still referenced the stale copy.
--
-- The consequence is not theoretical: a class created since that copy was last written
-- cannot be given a subject at all, because the foreign key refuses a row for an id the
-- copy has never heard of. Two of the demo's own classes were in exactly that state.
--
-- Checked before writing this: repointing orphans nothing. Every idClasses currently in
-- subject and class_material exists in `classes`.

-- Dropped and re-added in separate statements: MariaDB refuses to reuse a constraint
-- name inside a single ALTER, because the drop is not visible to the add.

ALTER TABLE subject DROP FOREIGN KEY subject_FK_1;
ALTER TABLE subject
  ADD CONSTRAINT subject_FK_1
    FOREIGN KEY (idClasses) REFERENCES classes (idClasses);

ALTER TABLE class_material DROP FOREIGN KEY class_material_ibfk_1;
ALTER TABLE class_material
  ADD CONSTRAINT class_material_ibfk_1
    FOREIGN KEY (idClasses) REFERENCES classes (idClasses);
