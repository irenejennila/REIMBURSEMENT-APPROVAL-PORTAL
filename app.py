import os
import base64
from datetime import datetime, date
from flask import Flask, request, jsonify, send_from_directory
from flask_cors import CORS
import mysql.connector
from reportlab.lib.pagesizes import letter
from reportlab.platypus import SimpleDocTemplate, Paragraph, Spacer, Table, TableStyle, Image
from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
from reportlab.lib import colors

app = Flask(__name__)
CORS(app)

# Database Configuration
db_config = {
    'host': 'localhost',
    'user': 'root',
    'password': '',
    'database': 'icf_reimbursement'
}

# Ensure directories exist
UPLOAD_DIR = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'uploads')
SIGNATURES_DIR = os.path.join(UPLOAD_DIR, 'signatures')
PDFS_DIR = os.path.join(UPLOAD_DIR, 'pdfs')

os.makedirs(SIGNATURES_DIR, exist_ok=True)
os.makedirs(PDFS_DIR, exist_ok=True)

def get_db_connection():
    return mysql.connector.connect(**db_config)

@app.route('/api/admin/login', methods=['POST'])
def admin_login():
    data = request.get_json() or {}
    username = data.get('username', '').strip()
    password = data.get('password', '').strip()

    if not username or not password:
        return jsonify({'success': False, 'message': 'Admin Username and Password are required.'}), 400

    try:
        conn = get_db_connection()
        cursor = conn.cursor(dictionary=True)
        query = "SELECT username, password FROM admins WHERE username = %s LIMIT 1"
        cursor.execute(query, (username,))
        admin = cursor.fetchone()
        cursor.close()
        conn.close()

        if admin and admin['password'] == password:
            return jsonify({
                'success': True,
                'admin': {
                    'username': admin['username']
                }
            })
        else:
            return jsonify({'success': False, 'message': 'Invalid Admin Username or Password.'}), 401
    except mysql.connector.Error as err:
        return jsonify({'success': False, 'message': f'Database error: {err}'}), 500

@app.route('/api/login', methods=['POST'])
def login():
    data = request.get_json() or {}
    employee_id = data.get('employee_id', '').strip()
    employee_name = data.get('employee_name', '').strip()
    
    print(f"DEBUG: Login attempt for ID='{employee_id}', Name='{employee_name}'")

    if not employee_id or not employee_name:
        return jsonify({'success': False, 'message': 'Employee ID and Name are required.'}), 400

    try:
        conn = get_db_connection()
        cursor = conn.cursor(dictionary=True)
        query = "SELECT employee_id, employee_name FROM employees WHERE UPPER(employee_id) = UPPER(%s) AND LOWER(employee_name) = LOWER(%s) LIMIT 1"
        cursor.execute(query, (employee_id, employee_name))
        employee = cursor.fetchone()
        cursor.close()
        conn.close()

        if employee:
            return jsonify({
                'success': True,
                'employee': {
                    'employee_id': employee['employee_id'],
                    'employee_name': employee['employee_name']
                }
            })
        else:
            return jsonify({'success': False, 'message': 'Invalid Employee ID or Employee Name.'}), 401
    except mysql.connector.Error as err:
        return jsonify({'success': False, 'message': f'Database error: {err}'}), 500

@app.route('/api/employee/<employee_id>', methods=['GET'])
def get_employee(employee_id):
    try:
        conn = get_db_connection()
        cursor = conn.cursor(dictionary=True)
        query = "SELECT * FROM employees WHERE employee_id = %s"
        cursor.execute(query, (employee_id,))
        employee = cursor.fetchone()
        
        # Fetch latest claim details (full details)
        latest_query = "SELECT * FROM reimbursements WHERE employee_id = %s ORDER BY apply_date DESC LIMIT 1"
        cursor.execute(latest_query, (employee_id,))
        latest_claim = cursor.fetchone()
        
        # Also fetch reimbursement history (no cost field anymore)
        history_query = "SELECT id, apply_date, patient_name, patient_relationship, pdf_path FROM reimbursements WHERE employee_id = %s ORDER BY apply_date DESC"
        cursor.execute(history_query, (employee_id,))
        history = cursor.fetchall()
        
        cursor.close()
        conn.close()
 
        if employee:
            # Format decimal for JSON
            employee['basic_pay'] = float(employee['basic_pay'])
            for h in history:
                h['apply_date'] = h['apply_date'].strftime('%Y-%m-%d')
                
            if latest_claim:
                latest_claim['basic_pay'] = float(latest_claim['basic_pay'])
                latest_claim['apply_date'] = latest_claim['apply_date'].strftime('%Y-%m-%d')
                
            return jsonify({
                'success': True,
                'employee': employee,
                'latest_claim': latest_claim,
                'history': history
            })
        else:
            return jsonify({'success': False, 'message': 'Employee not found.'}), 404
    except mysql.connector.Error as err:
        return jsonify({'success': False, 'message': f'Database error: {err}'}), 500

@app.route('/api/reimbursement/check/<employee_id>', methods=['GET'])
def check_limit(employee_id):
    try:
        conn = get_db_connection()
        cursor = conn.cursor(dictionary=True)
        query = "SELECT apply_date FROM reimbursements WHERE employee_id = %s ORDER BY apply_date DESC LIMIT 1"
        cursor.execute(query, (employee_id,))
        last_reimbursement = cursor.fetchone()
        cursor.close()
        conn.close()

        if last_reimbursement:
            last_date = last_reimbursement['apply_date']
            today = date.today()
            years_diff = (today - last_date).days / 365.25
            if years_diff < 5.0:
                next_eligible_date = last_date.replace(year=last_date.year + 5)
                return jsonify({
                    'allowed': False,
                    'last_applied': last_date.strftime('%Y-%m-%d'),
                    'next_eligible': next_eligible_date.strftime('%Y-%m-%d'),
                    'years_remaining': round(5.0 - years_diff, 1)
                })

        return jsonify({'allowed': True})
    except mysql.connector.Error as err:
        return jsonify({'success': False, 'message': f'Database error: {err}'}), 500

@app.route('/api/reimbursement/apply', methods=['POST'])
def apply_reimbursement():
    data = request.get_json() or {}
    employee_id = data.get('employee_id', '').strip()
    patient_name = data.get('patient_name', '').strip()
    out_patient_regn_no = data.get('out_patient_regn_no', '').strip()
    patient_relationship = data.get('patient_relationship', '').strip()
    relhs_no = data.get('relhs_no', '').strip()
    token_no = data.get('token_no', '').strip()
    basic_pay_str = str(data.get('basic_pay', '0')).strip()
    provisional_diagnosis = data.get('provisional_diagnosis', '').strip()
    pta_reports_re = data.get('pta_reports_re', '').strip()
    pta_reports_le = data.get('pta_reports_le', '').strip()
    date_of_last_procurement = data.get('date_of_last_procurement', '').strip()
    recommendation = data.get('recommendation', '').strip()
    patient_mobile = data.get('patient_mobile', '').strip()
    patient_address = data.get('patient_address', '').strip()

    if not all([employee_id, patient_name, out_patient_regn_no, patient_relationship, relhs_no]):
        return jsonify({'success': False, 'message': 'Required fields (Employee ID, Patient Name, OP Regn No, Relationship, and RELHS No) are missing.'}), 400

    try:
        basic_pay = float(basic_pay_str)
    except ValueError:
        basic_pay = 0.0

    try:
        conn = get_db_connection()
        cursor = conn.cursor(dictionary=True)

        # 1. Fetch employee details
        cursor.execute("SELECT * FROM employees WHERE employee_id = %s", (employee_id,))
        employee = cursor.fetchone()
        if not employee:
            cursor.close()
            conn.close()
            return jsonify({'success': False, 'message': 'Employee not found.'}), 404

        # 2. Re-check 5 year limit
        cursor.execute("SELECT apply_date FROM reimbursements WHERE employee_id = %s ORDER BY apply_date DESC LIMIT 1", (employee_id,))
        last_reimbursement = cursor.fetchone()
        if last_reimbursement:
            last_date = last_reimbursement['apply_date']
            years_diff = (date.today() - last_date).days / 365.25
            if years_diff < 5.0:
                cursor.close()
                conn.close()
                return jsonify({'success': False, 'message': 'Error: You can only apply for hearing aid recommendation once in 5 years.'}), 400

        timestamp = datetime.now().strftime('%Y%m%d_%H%M%S')
        pdf_filename = f"reimbursement_{employee_id}_{timestamp}_draft.pdf"
        
        # Paths for Draft PDF
        pdf_filepath = os.path.join(PDFS_DIR, pdf_filename)
        db_pdf_path = f"uploads/pdfs/{pdf_filename}"
        
        # 4. Insert record into DB first with empty signature image path
        insert_query = (
            "INSERT INTO reimbursements "
            "(employee_id, patient_name, out_patient_regn_no, patient_relationship, relhs_no, "
            " token_no, basic_pay, provisional_diagnosis, pta_reports_re, pta_reports_le, "
            " date_of_last_procurement, recommendation, patient_mobile, patient_address, "
            " apply_date, signature_img_path, pdf_path) "
            "VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)"
        )
        
        apply_dt = date.today()
        cursor.execute(insert_query, (
            employee_id, patient_name, out_patient_regn_no, patient_relationship, relhs_no,
            token_no, basic_pay, provisional_diagnosis, pta_reports_re, pta_reports_le,
            date_of_last_procurement, recommendation, patient_mobile, patient_address,
            apply_dt, "", db_pdf_path
        ))
        
        conn.commit()
        claim_id = cursor.lastrowid
        
        # 5. Fetch details from DB to generate Draft PDF
        cursor.execute("SELECT * FROM reimbursements WHERE id = %s", (claim_id,))
        claim = cursor.fetchone()
        
        cursor.close()
        conn.close()

        # 6. Generate Draft PDF using ReportLab using DB-sourced data
        generate_pdf_report(pdf_filepath, 
                            claim['employee_id'], 
                            claim['patient_name'], 
                            claim['out_patient_regn_no'], 
                            claim['patient_relationship'], 
                            claim['relhs_no'], 
                            claim['token_no'], 
                            float(claim['basic_pay']), 
                            claim['provisional_diagnosis'], 
                            claim['pta_reports_re'], 
                            claim['pta_reports_le'], 
                            claim['date_of_last_procurement'], 
                            claim['recommendation'], 
                            claim['patient_mobile'], 
                            claim['patient_address'], 
                            "")

        return jsonify({
            'success': True,
            'message': 'Reimbursement details submitted and draft PDF generated successfully!',
            'id': claim_id,
            'pdf_path': db_pdf_path
        })

    except Exception as e:
        return jsonify({'success': False, 'message': f'Server error: {str(e)}'}), 500

def generate_pdf_report(filepath, employee_id, patient_name, out_patient_regn_no, patient_relationship, relhs_no, token_no, basic_pay, provisional_diagnosis, pta_reports_re, pta_reports_le, date_of_last_procurement, recommendation, patient_mobile, patient_address, sig_path):
    doc_template = SimpleDocTemplate(filepath, pagesize=letter, rightMargin=36, leftMargin=36, topMargin=36, bottomMargin=36)
    story = []
    
    styles = getSampleStyleSheet()
    
    body_style = ParagraphStyle(
        'GovBody',
        parent=styles['Normal'],
        fontName='Helvetica',
        fontSize=9.5,
        leading=13
    )

    body_bold = ParagraphStyle(
        'GovBodyBold',
        parent=styles['Normal'],
        fontName='Helvetica-Bold',
        fontSize=9.5,
        leading=13
    )
    
    # 1. Header Row
    logo_path = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'indian_railways_logo.png')
    logo_img = Image(logo_path, width=54, height=54) if os.path.exists(logo_path) else Paragraph("[EMBLEM]", body_bold)
    
    header_text_style = ParagraphStyle(
        'HeaderText',
        parent=styles['Normal'],
        fontName='Helvetica-Bold',
        fontSize=12,
        leading=14,
        alignment=1 # Center
    )
    header_sub_style = ParagraphStyle(
        'HeaderSubText',
        parent=styles['Normal'],
        fontName='Helvetica',
        fontSize=8.5,
        leading=10,
        alignment=1 # Center
    )
    
    header_left = logo_img
    header_center = [
        Paragraph("<b>RECOMMENDATION FORM FOR HEARING AID</b>", header_text_style),
        Spacer(1, 4),
        Paragraph("Sub: Referral of patient for procuring Hearing Aid", header_sub_style),
        Spacer(1, 2),
        Paragraph("****", header_sub_style)
    ]
    
    right_text_style = ParagraphStyle(
        'RightText',
        parent=styles['Normal'],
        fontName='Helvetica',
        fontSize=9,
        leading=11,
        alignment=2 # Right
    )
    
    today_str = date.today().strftime('%d/%m/%Y')
    header_right = [
        Paragraph("Office of the PCMO", ParagraphStyle('PCMO', parent=right_text_style, fontName='Helvetica-Bold')),
        Spacer(1, 4),
        Paragraph(f"Date: {today_str}", right_text_style)
    ]
    
    header_table = Table([[header_left, header_center, header_right]], colWidths=[70, 310, 160])
    header_table.setStyle(TableStyle([
        ('VALIGN', (0,0), (-1,-1), 'TOP'),
        ('BOTTOMPADDING', (0,0), (-1,-1), 0),
        ('TOPPADDING', (0,0), (-1,-1), 0),
    ]))
    story.append(header_table)
    story.append(Spacer(1, 15))
    
    # 2. Main Medical Fields Table (Grid matching the PCMO image style)
    reimb_rows = [
        [Paragraph("<b>NAME OF THE PATIENT</b>", body_style), Paragraph(f": {patient_name}", body_style)],
        [Paragraph("<b>OUT PATIENT REGN.NO</b>", body_style), Paragraph(f": {out_patient_regn_no}", body_style)],
        [Paragraph("<b>RELATIONSHIP WITH EMPLOYEE</b>", body_style), Paragraph(f": {patient_relationship}", body_style)],
        [Paragraph("<b>EMP. NUMBER/RELHS.NO</b>", body_style), Paragraph(f": Emp: {employee_id} / RE- {relhs_no}", body_style)],
        [Paragraph("<b>TOKEN.No</b>", body_style), Paragraph(f": {token_no}", body_style)],
        [Paragraph("<b>BASIC PAY</b>", body_style), Paragraph(f": {basic_pay}", body_style)],
        [Paragraph("<b>PROVISIONAL DIAGNOSIS</b>", body_style), Paragraph(f": {provisional_diagnosis}", body_style)],
        [Paragraph("<b>PTA REPORTS: RE</b>", body_style), Paragraph(f": {pta_reports_re}", body_style)],
        [Paragraph("<b>             LE</b>", body_style), Paragraph(f": {pta_reports_le}", body_style)],
        [Paragraph("<b>DATE OF LAST PROCUREMENT</b>", body_style), Paragraph(f": {date_of_last_procurement}", body_style)],
        [Paragraph("<b>Recommendation</b>", body_style), Paragraph(f": {recommendation}", body_style)],
    ]
    
    t_fields = Table(reimb_rows, colWidths=[200, 340])
    t_fields.setStyle(TableStyle([
        ('VALIGN', (0,0), (-1,-1), 'TOP'),
        ('BOTTOMPADDING', (0,0), (-1,-1), 4),
        ('TOPPADDING', (0,0), (-1,-1), 4),
    ]))
    story.append(t_fields)
    story.append(Spacer(1, 15))
    
    # 3. Disclaimer and referral text blocks
    story.append(Paragraph("The above Patient is referred for procuring Hearing Aid.", ParagraphStyle('ReferredText', parent=body_style, fontName='Helvetica', fontSize=9.5, leading=12)))
    story.append(Spacer(1, 6))
    story.append(Paragraph("<u>The charges for the above Machine/Instruments may be collected from the patient, and bill may be handed over to him/her.</u>", ParagraphStyle('DisclaimerText', parent=body_style, fontName='Helvetica-Bold', fontSize=9.5, leading=13)))
    story.append(Spacer(1, 10))
    story.append(Paragraph("Thanking You", ParagraphStyle('ThanksText', parent=body_style, fontName='Helvetica', fontSize=9.5, leading=12)))
    story.append(Spacer(1, 20))
    
    # 4. Footer blocks (Mobile / Address on Left, Signature of Recommending Officer on Right)
    left_block = [
        Paragraph(f"Mob: {patient_mobile}", body_bold),
        Spacer(1, 6),
        Paragraph(f"Patient address: {patient_address}", body_style)
    ]
    
    right_block = [
        Paragraph("<b>Signature of recommending officer,</b>", ParagraphStyle('RecOfficer', parent=body_style, alignment=2)),
        Spacer(1, 5)
    ]
    
    if os.path.exists(sig_path):
        right_block.append(Table([[Image(sig_path, width=120, height=45)]], colWidths=[270], style=[
            ('ALIGN', (0,0), (-1,-1), 'RIGHT'),
            ('VALIGN', (0,0), (-1,-1), 'TOP'),
            ('BOTTOMPADDING', (0,0), (-1,-1), 0),
            ('TOPPADDING', (0,0), (-1,-1), 0),
        ]))
    else:
        right_block.append(Paragraph("[Digital Signature Pending Approval]", ParagraphStyle('NoSig', parent=body_style, alignment=2, fontName='Helvetica-BoldOblique', textColor=colors.HexColor('#ef4444'))))
        
    right_block.append(Spacer(1, 5))
    right_block.append(Paragraph("<b>Sr.DMO/ENT RH//ICF.</b>", ParagraphStyle('DMOText', parent=body_style, alignment=2)))

    bottom_table = Table([[left_block, right_block]], colWidths=[270, 270])
    bottom_table.setStyle(TableStyle([
        ('VALIGN', (0,0), (-1,-1), 'TOP'),
        ('BOTTOMPADDING', (0,0), (-1,-1), 0),
        ('TOPPADDING', (0,0), (-1,-1), 0),
    ]))
    story.append(bottom_table)
    
    doc_template.build(story)

@app.route('/api/reimbursement/<claim_id>', methods=['GET'])
def get_reimbursement(claim_id):
    try:
        conn = get_db_connection()
        cursor = conn.cursor(dictionary=True)
        query = "SELECT r.*, e.employee_name, e.branch, e.pta_number FROM reimbursements r JOIN employees e ON r.employee_id = e.employee_id WHERE r.id = %s"
        cursor.execute(query, (claim_id,))
        claim = cursor.fetchone()
        cursor.close()
        conn.close()

        if claim:
            claim['basic_pay'] = float(claim['basic_pay'])
            claim['apply_date'] = claim['apply_date'].strftime('%Y-%m-%d')
            return jsonify({
                'success': True,
                'claim': claim
            })
        else:
            return jsonify({'success': False, 'message': 'Reimbursement claim not found.'}), 404
    except mysql.connector.Error as err:
        return jsonify({'success': False, 'message': f'Database error: {err}'}), 500

@app.route('/api/reimbursement/approve/<claim_id>', methods=['POST'])
def approve_reimbursement(claim_id):
    data = request.get_json() or {}
    signature_data = data.get('signature_data', '').strip()
    
    if not signature_data:
        return jsonify({'success': False, 'message': 'Signature data is required to approve the reimbursement.'}), 400
        
    try:
        conn = get_db_connection()
        cursor = conn.cursor(dictionary=True)
        
        # Fetch the reimbursement details
        query = "SELECT * FROM reimbursements WHERE id = %s"
        cursor.execute(query, (claim_id,))
        claim = cursor.fetchone()
        
        if not claim:
            cursor.close()
            conn.close()
            return jsonify({'success': False, 'message': 'Reimbursement claim not found.'}), 404
            
        employee_id = claim['employee_id']
        timestamp = datetime.now().strftime('%Y%m%d_%H%M%S')
        
        # Save signature image
        sig_filename = f"sig_{employee_id}_{timestamp}.png"
        sig_filepath = os.path.join(SIGNATURES_DIR, sig_filename)
        
        # Decode base64 signature
        if ',' in signature_data:
            signature_data = signature_data.split(',')[1]
            
        with open(sig_filepath, "wb") as fh:
            fh.write(base64.b64decode(signature_data))
            
        db_sig_path = f"uploads/signatures/{sig_filename}"
        
        # Define Final PDF path
        pdf_filename = f"reimbursement_{employee_id}_{timestamp}_approved.pdf"
        pdf_filepath = os.path.join(PDFS_DIR, pdf_filename)
        db_pdf_path = f"uploads/pdfs/{pdf_filename}"
        
        # Generate the Final PDF containing the signature
        generate_pdf_report(pdf_filepath, 
                            claim['employee_id'], 
                            claim['patient_name'], 
                            claim['out_patient_regn_no'], 
                            claim['patient_relationship'], 
                            claim['relhs_no'], 
                            claim['token_no'], 
                            float(claim['basic_pay']), 
                            claim['provisional_diagnosis'], 
                            claim['pta_reports_re'], 
                            claim['pta_reports_le'], 
                            claim['date_of_last_procurement'], 
                            claim['recommendation'], 
                            claim['patient_mobile'], 
                            claim['patient_address'], 
                            sig_filepath)
                            
        # Update database with signature path and final approved PDF path
        update_query = "UPDATE reimbursements SET signature_img_path = %s, pdf_path = %s WHERE id = %s"
        cursor.execute(update_query, (db_sig_path, db_pdf_path, claim_id))
        conn.commit()
        
        cursor.close()
        conn.close()
        
        return jsonify({
            'success': True,
            'message': 'Reimbursement claim approved and signed successfully!',
            'pdf_path': db_pdf_path,
            'signature_path': db_sig_path
        })
        
    except Exception as e:
        return jsonify({'success': False, 'message': f'Server error: {str(e)}'}), 500

@app.route('/uploads/<path:filename>')
def serve_uploads(filename):
    return send_from_directory(UPLOAD_DIR, filename)

if __name__ == '__main__':
    app.run(port=5000, debug=True)
