delimiter;

create table if not exists `mail_otp_rate_limit` (
    `login` varchar(255) not null,
    `error_count` int not null default 0,
    `last_mail_send` timestamp null default current_timestamp(),
    primary key (`login`)
);



create table if not exists `vm_application_states` (
    `id` int not null ,
    `name` varchar(255) not null,
    primary key (`id`)
);



-- use_in_form for applications
-- use_in_candidates_form for accepted applications (> candidates)
alter table vm_application_states add column if not exists `use_in_form` tinyint not null default 0;
alter table vm_application_states add column if not exists `use_in_candidates_form` tinyint not null default 0;


insert ignore into `vm_application_states` (`id`, `name`, `use_in_form`, `use_in_candidates_form`) values
(-2, 'Zurückgezogen', 0, 0),
(-1, 'Entwurf', 0, 0),
(0, 'Anfrage', 0, 0),
(1, 'Eingereicht', 1, 0),
(2, 'Angenommen', 0, 1),
(3, 'Abgelehnt', 0, 1),
(100, 'finalisiert', 0, 1);

/*

*/

/* Auswahllisten für das Kandidaturformular; Inhalte werden vom Admin gepflegt (siehe README.md) */

create table if not exists `vm_application_wahlgruppen` (
    `id` varchar(50) not null,
    `name` varchar(255) not null,
    `sortierung` int not null default 0,
    primary key (`id`)
);

create table if not exists `vm_application_unterwahlgruppen` (
    `id` varchar(50) not null,
    `wahlgruppe` varchar(50) not null,
    `name` varchar(255) not null,
    `sortierung` int not null default 0,
    primary key (`id`),
    constraint `fk_vm_application_unterwahlgruppe` foreign key (`wahlgruppe`)
        references `vm_application_wahlgruppen`(`id`)
        on update cascade on delete cascade
);

create table if not exists `vm_application_funktionen` (
    `id` varchar(50) not null,
    `name` varchar(255) not null,
    `sortierung` int not null default 0,
    primary key (`id`)
);

create table if not exists `vm_application_beschaeftigte` (
    `id` varchar(50) not null,
    `name` varchar(255) not null,
    `sortierung` int not null default 0,
    primary key (`id`)
);

create table if not exists `vm_application_bezirke` (
    `id` varchar(50) not null,
    `name` varchar(255) not null,
    `sortierung` int not null default 0,
    primary key (`id`)
);

create table if not exists `vm_application` (
    `email` varchar(255) not null,
    `state` integer default 0,
    `created_at` timestamp null default current_timestamp(),
    `updated_at` timestamp null default current_timestamp() on update current_timestamp(),
    `last_updated_by` varchar(255) null,
    constraint `fk_vm_application_state` foreign key (`state`) references `vm_application_states`(`id`) 
    on update cascade on delete restrict,
    `form` json not null,
    primary key (`email`)
) WITH SYSTEM VERSIONING;

delimiter //


INSERT ignore INTO system_settings (system_settings_id, label, datatype, property, min_quorum)
VALUES ('vm_application.finalized', 'Finalisierungen ab dem', 'date', curdate()+interval 2 month, 1) //

INSERT ignore INTO system_settings_user_access (system_settings_id, groupname) VALUES ('vm_application.finalized', 'administration') //

create trigger if not exists `vm_application_before_update`
before update on `vm_application`
for each row
begin
    DECLARE message varchar(4000);
    if new.state=100 and old.state<>100 then
        if (getSystemSettingDate('vm_application.finalized')>now()) then
            set message = concat('Finalisierung noch nicht erlaubt', ' bis ', getSystemSettingDate('vm_application.finalized'), '. (siehe Systemeinstellungen: vm_application.finalized)');
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = message;
        end if;
    end if;
end//

delimiter ;

-- alter table vm_application add column if not exists  last_updated_by varchar(255) null;
update vm_application set  last_updated_by = email where last_updated_by is null;

/* ds-Registrierung: ohne diese Metadaten laufen dstable()-Lese-/Schreibzugriffe
   aus den CMS-Templates ins Leere (entspricht dem Backoffice-"DDL-Refresh") */
call fill_ds('mail_otp_rate_limit');
call fill_ds_column('mail_otp_rate_limit');
call fill_ds('vm_application_states');
call fill_ds_column('vm_application_states');
call fill_ds('vm_application_wahlgruppen');
call fill_ds_column('vm_application_wahlgruppen');
call fill_ds('vm_application_unterwahlgruppen');
call fill_ds_column('vm_application_unterwahlgruppen');
call fill_ds_reference_table('vm_application_unterwahlgruppen');
call fill_ds('vm_application_funktionen');
call fill_ds_column('vm_application_funktionen');
call fill_ds('vm_application_beschaeftigte');
call fill_ds_column('vm_application_beschaeftigte');
call fill_ds('vm_application_bezirke');
call fill_ds_column('vm_application_bezirke');
call fill_ds('vm_application');
call fill_ds_column('vm_application');
call fill_ds_reference_table('vm_application');

/* Zugriffsrechte für den CMS-Web-Benutzer (Rolle public-cms) und das Backoffice */
insert ignore into ds_access (`role`, `table_name`, `read`, `write`, `delete`, `append`, `existsreal`) values
('administration', 'mail_otp_rate_limit', 1, 1, 1, 1, 1),
('public-cms', 'mail_otp_rate_limit', 1, 1, 0, 1, 1),
('administration', 'vm_application_states', 1, 1, 1, 1, 1),
('public-cms', 'vm_application_states', 1, 0, 0, 0, 1),
('administration', 'vm_application_wahlgruppen', 1, 1, 1, 1, 1),
('public-cms', 'vm_application_wahlgruppen', 1, 0, 0, 0, 1),
('administration', 'vm_application_unterwahlgruppen', 1, 1, 1, 1, 1),
('public-cms', 'vm_application_unterwahlgruppen', 1, 0, 0, 0, 1),
('administration', 'vm_application_funktionen', 1, 1, 1, 1, 1),
('public-cms', 'vm_application_funktionen', 1, 0, 0, 0, 1),
('administration', 'vm_application_beschaeftigte', 1, 1, 1, 1, 1),
('public-cms', 'vm_application_beschaeftigte', 1, 0, 0, 0, 1),
('administration', 'vm_application_bezirke', 1, 1, 1, 1, 1),
('public-cms', 'vm_application_bezirke', 1, 0, 0, 0, 1),
('administration', 'vm_application', 1, 1, 1, 1, 1),
('public-cms', 'vm_application', 1, 1, 0, 1, 1);


-- optional: enable system versioning for the vm_application table
-- ALTER TABLE vm_application ADD SYSTEM VERSIONING; 
