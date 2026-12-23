delimiter ;

create table if not exists  vm_application_fields_types (
    field_type varchar(255) primary key,
    field_label varchar(255) not null
);

insert ignore into vm_application_fields_types (field_type, field_label) values
('text', 'Text'),
('number', 'Number'),
('langtext', 'Long Text'),
('date', 'Date'),
('url', 'URL'),
('email', 'Email'),
('boolean', 'Boolean');


create table if not exists  vm_application_fields (
    field_name varchar(255) primary key not null,
    field_label varchar(255) not null,
    field_type varchar(255) not null,
    field_required boolean not null default 0,
    
    field_backend_visible boolean not null default 1,
    field_backend_editable boolean not null default 1,
    
    field_section varchar(255),
    sort_order int not null default 0,
    foreign key (field_type) references vm_application_fields_types(field_type)
);

alter table vm_application_fields
    add column if not exists field_list_visible boolean not null default 0,
    add column if not exists field_list_filter boolean not null default 0;

call fill_ds('vm_application_fields');
call fill_ds('vm_application_fields_types');
call fill_ds_column('vm_application_fields');
call fill_ds_column('vm_application_fields_types');
call fill_ds_reference_table('vm_application_fields');
