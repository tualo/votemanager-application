delimiter ;

insert ignore into tualocms_page (tualocms_page, path, pug_file, title)
values ('kandidaten', '/kandidaten', 'vm-application', 'Kandidatenportal');

/* Gemeinsame Impressum-Seite für Bewerbungs- und Kandidatenportal */
insert ignore into tualocms_page (tualocms_page, path, pug_file, title)
values ('impressum', '/impressum', 'vm-application-impressum', 'Impressum');

insert ignore into tualocms_page_middleware (tualocms_page, tualocms_middleware, position)
values
('impressum', '\\Tualo\\Office\\CMS\\CMSMiddleware\\Session', 1),
('impressum', '\\Tualo\\Office\\CMS\\CMSMiddleware\\Request', 2),
('impressum', '\\Tualo\\Office\\PUG\\CMSMiddleware\\PUG', 3);

insert ignore into tualocms_page_middleware (tualocms_page, tualocms_middleware, position)
values
-- ('kandidaten', '\\Tualo\\Office\\CMS\\CMSMiddleware\\Session', 1),
('kandidaten', '\\Tualo\\Office\\CMS\\CMSMiddleware\\Request', 2),
('kandidaten', '\\Tualo\\Office\\Mail\\CMSMiddleware\\Mail', 3),
('kandidaten', '\\Tualo\\Office\\PUG\\CMSMiddleware\\PUG', 4),
('kandidaten', '\\Tualo\\Office\\CMS\\CMSMiddleware\\UserData', 5);


insert ignore into vm_application_wahlgruppen (id, name, sortierung) values
('1', 'Industrie', 1),
('2', 'Handel', 2);

insert ignore into vm_application_unterwahlgruppen (id, wahlgruppe, name, sortierung) values
('1a', '1', 'Verarbeitendes Gewerbe', 1),
('1b', '1', 'Maschinenbau', 2);