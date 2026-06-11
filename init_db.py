import mysql.connector
from mysql.connector import errorcode

# Database configuration
db_config = {
    'host': 'localhost',
    'user': 'root',
    'password': ''
}

db_name = 'icf_reimbursement'

def create_database(cursor):
    try:
        cursor.execute(f"CREATE DATABASE {db_name} DEFAULT CHARACTER SET 'utf8'")
        print(f"Database {db_name} created successfully.")
    except mysql.connector.Error as err:
        print(f"Failed creating database: {err}")
        exit(1)

def main():
    try:
        conn = mysql.connector.connect(**db_config)
    except mysql.connector.Error as err:
        print(f"Connection failed: {err}")
        return

    cursor = conn.cursor()
    
    # Create database if not exists
    try:
        cursor.execute(f"USE {db_name}")
        print(f"Using database: {db_name}")
    except mysql.connector.Error as err:
        if err.errno == errorcode.ER_BAD_DB_ERROR:
            create_database(cursor)
            conn.database = db_name
        else:
            print(err)
            exit(1)

    # Tables definition
    TABLES = {}
    TABLES['employees'] = (
        "CREATE TABLE `employees` ("
        "  `employee_id` varchar(50) NOT NULL,"
        "  `employee_name` varchar(100) NOT NULL,"
        "  `years_of_experience` int NOT NULL,"
        "  `basic_pay` decimal(10,2) NOT NULL,"
        "  `pta_number` varchar(50) NOT NULL,"
        "  `relationship` varchar(50) NOT NULL,"
        "  `contact_number` varchar(20) NOT NULL,"
        "  `address` text NOT NULL,"
        "  `branch` varchar(100) NOT NULL,"
        "  PRIMARY KEY (`employee_id`)"
        ") ENGINE=InnoDB"
    )

    TABLES['reimbursements'] = (
        "CREATE TABLE `reimbursements` ("
        "  `id` int AUTO_INCREMENT NOT NULL,"
        "  `employee_id` varchar(50) NOT NULL,"
        "  `patient_name` varchar(100) NOT NULL,"
        "  `out_patient_regn_no` varchar(50) NOT NULL,"
        "  `patient_relationship` varchar(50) NOT NULL,"
        "  `relhs_no` varchar(50) NOT NULL,"
        "  `token_no` varchar(50) NOT NULL,"
        "  `basic_pay` decimal(10,2) NOT NULL,"
        "  `provisional_diagnosis` text NOT NULL,"
        "  `pta_reports_re` varchar(50) NOT NULL,"
        "  `pta_reports_le` varchar(50) NOT NULL,"
        "  `date_of_last_procurement` varchar(50) NOT NULL,"
        "  `recommendation` text NOT NULL,"
        "  `patient_mobile` varchar(20) NOT NULL,"
        "  `patient_address` text NOT NULL,"
        "  `apply_date` date NOT NULL,"
        "  `signature_img_path` varchar(255) NOT NULL,"
        "  `pdf_path` varchar(255) NOT NULL,"
        "  PRIMARY KEY (`id`),"
        "  FOREIGN KEY (`employee_id`) REFERENCES `employees` (`employee_id`)"
        ") ENGINE=InnoDB"
    )

    TABLES['admins'] = (
        "CREATE TABLE `admins` ("
        "  `username` varchar(50) NOT NULL,"
        "  `password` varchar(100) NOT NULL,"
        "  PRIMARY KEY (`username`)"
        ") ENGINE=InnoDB"
    )

    # Drop reimbursements first because of foreign key dependency, then others if needed
    try:
        cursor.execute("DROP TABLE IF EXISTS reimbursements")
        print("Dropped table 'reimbursements' if it existed.")
    except mysql.connector.Error as err:
        print(f"Failed to drop table 'reimbursements': {err}")

    for table_name in TABLES:
        table_description = TABLES[table_name]
        try:
            print(f"Creating table {table_name}: ", end="")
            cursor.execute(table_description)
            print("OK")
        except mysql.connector.Error as err:
            if err.errno == errorcode.ER_TABLE_EXISTS_ERROR:
                print("already exists.")
            else:
                print(err.msg)

    # Insert sample employee data
    sample_employees = [
        (
            "ICF001",
            "Test Employee",
            12,
            56100.00,
            "PTA-99827",
            "Married (2 Dependents)",
            "9876543210",
            "Railway Quarters No. 45-B, ICF Colony, Chennai - 600038",
            "Shell Division"
        ),
        (
            "ICF002",
            "Aravind Swamy",
            8,
            47600.00,
            "PTA-10293",
            "Married (3 Dependents)",
            "9123456789",
            "Block 3, Type-III Quarters, ICF South Colony, Chennai - 600038",
            "Furnishing Division"
        ),
        (
            "ICF003",
            "Meera Nair",
            15,
            69700.00,
            "PTA-54321",
            "Married (1 Dependent)",
            "9845012345",
            "No. 12, Park Road, ICF West Colony, Chennai - 600038",
            "Design Wing"
        ),
        (
            "ICF004",
            "Rajesh Kumar",
            4,
            35400.00,
            "PTA-00812",
            "Single",
            "9900112233",
            "Hostel Room 104, ICF Apprentices Hostel, Chennai - 600038",
            "Electrical Workshop"
        ),
        (
            "ICF005",
            "Priya Sharma",
            20,
            82400.00,
            "PTA-90807",
            "Married (2 Dependents)",
            "9776655443",
            "B-24, Officers Quarters, ICF North Colony, Chennai - 600038",
            "Personnel Department"
        )
    ]

    insert_employee_query = (
        "INSERT INTO employees (employee_id, employee_name, years_of_experience, basic_pay, pta_number, relationship, contact_number, address, branch) "
        "VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s) "
        "ON DUPLICATE KEY UPDATE employee_name=VALUES(employee_name), years_of_experience=VALUES(years_of_experience), basic_pay=VALUES(basic_pay), pta_number=VALUES(pta_number), relationship=VALUES(relationship), contact_number=VALUES(contact_number), address=VALUES(address), branch=VALUES(branch)"
    )

    try:
        cursor.executemany(insert_employee_query, sample_employees)
        conn.commit()
        print(f"Successfully inserted/updated {cursor.rowcount} sample employees.")
    except mysql.connector.Error as err:
        print(f"Failed to insert sample employees: {err}")

    # Seed default Admin Credentials
    sample_admins = [
        ("admin", "admin123"),
        ("icf_admin", "railway2026")
    ]
    insert_admin_query = (
        "INSERT INTO admins (username, password) "
        "VALUES (%s, %s) "
        "ON DUPLICATE KEY UPDATE password=VALUES(password)"
    )
    try:
        cursor.executemany(insert_admin_query, sample_admins)
        conn.commit()
        print(f"Successfully inserted/updated {cursor.rowcount} sample admins.")
    except mysql.connector.Error as err:
        print(f"Failed to insert sample admins: {err}")

    # Seed sample reimbursement claims (older than 5 years) to enable auto-prefill
    sample_reimbursements = [
        (
            "ICF001",
            "Shri. Test Employee (Self)",
            "10023",
            "Self",
            "RE-99827",
            "101",
            56100.00,
            "Bilateral Sensory Neural Hearing Loss",
            "45 dB",
            "50 dB",
            "12/05/2018",
            "Referred for procuring Hearing Aid",
            "9876543210",
            "Railway Quarters No. 45-B, ICF Colony, Chennai - 600038",
            "2020-01-01",
            "",
            ""
        ),
        (
            "ICF002",
            "Shri. Aravind Swamy (Self)",
            "21901",
            "Self",
            "RE-10293",
            "202",
            47600.00,
            "Bilateral Sensory Neural Hearing Loss",
            "55 dB",
            "60 dB",
            "19/10/2015",
            "Referred for procuring Hearing Aid",
            "9123456789",
            "Block 3, Type-III Quarters, ICF South Colony, Chennai - 600038",
            "2020-01-01",
            "",
            ""
        ),
        (
            "ICF003",
            "Smt. Meera Nair (Self)",
            "30512",
            "Self",
            "RE-54321",
            "303",
            69700.00,
            "Bilateral Sensory Neural Hearing Loss",
            "48 dB",
            "52 dB",
            "25/08/2017",
            "Referred for procuring Hearing Aid",
            "9845012345",
            "No. 12, Park Road, ICF West Colony, Chennai - 600038",
            "2020-01-01",
            "",
            ""
        )
    ]
    
    insert_reimbursement_query = (
        "INSERT INTO reimbursements (employee_id, patient_name, out_patient_regn_no, patient_relationship, relhs_no, token_no, basic_pay, provisional_diagnosis, pta_reports_re, pta_reports_le, date_of_last_procurement, recommendation, patient_mobile, patient_address, apply_date, signature_img_path, pdf_path) "
        "VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)"
    )

    try:
        cursor.executemany(insert_reimbursement_query, sample_reimbursements)
        conn.commit()
        print(f"Successfully inserted/updated {cursor.rowcount} sample reimbursement claims.")
    except mysql.connector.Error as err:
        print(f"Failed to insert sample reimbursement claims: {err}")

    cursor.close()
    conn.close()
    print("Database initialization complete.")

if __name__ == '__main__':
    main()
