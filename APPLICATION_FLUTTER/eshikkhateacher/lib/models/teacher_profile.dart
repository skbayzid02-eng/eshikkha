double _asDouble(dynamic v, [double fallback = 0.0]) {
  if (v == null) return fallback;
  if (v is num) return v.toDouble();
  return double.tryParse(v.toString()) ?? fallback;
}

int? _asIntOrNull(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

class TeacherProfile {
  final int? id;
  final int? userId;
  final String name;
  final String employeeId;
  final String? photo;
  final String designation;
  final String department;
  final String? phone;
  final String? email;
  final String? qualification;
  final String? joiningDate;
  final String status;

  const TeacherProfile({
    this.id,
    this.userId,
    required this.name,
    required this.employeeId,
    this.photo,
    required this.designation,
    required this.department,
    this.phone,
    this.email,
    this.qualification,
    this.joiningDate,
    this.status = 'active',
  });

  factory TeacherProfile.fromJson(Map<String, dynamic> json) {
    final rawPhoto = (json['photo'] ?? json['avatar'])?.toString().trim();
    return TeacherProfile(
      id: _asIntOrNull(json['id']),
      userId: _asIntOrNull(json['user_id']),
      name: (json['name'] ?? 'শিক্ষক').toString(),
      employeeId: (json['employee_id'] ?? '').toString(),
      photo: (rawPhoto != null && rawPhoto.isNotEmpty) ? rawPhoto : null,
      designation: (json['designation'] ?? 'সহকারী শিক্ষক').toString(),
      department: (json['department'] ?? 'সাধারণ').toString(),
      phone: json['phone']?.toString(),
      email: json['email']?.toString(),
      qualification: json['qualification']?.toString(),
      joiningDate: json['joining_date']?.toString(),
      status: (json['status'] ?? 'active').toString(),
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'user_id': userId,
        'name': name,
        'employee_id': employeeId,
        'photo': photo,
        'designation': designation,
        'department': department,
        'phone': phone,
        'email': email,
        'qualification': qualification,
        'joining_date': joiningDate,
        'status': status,
      };

  String get initials {
    final parts = name.trim().split(RegExp(r'\s+'));
    if (parts.isEmpty || parts.first.isEmpty) return 'T';
    if (parts.length == 1) return parts.first.substring(0, 1).toUpperCase();
    return (parts.first.substring(0, 1) + parts[1].substring(0, 1)).toUpperCase();
  }
}

class InstitutionInfo {
  final int? id;
  final String name;
  final String? code;
  final String? eiin;
  final String? type;
  final String? logo;
  final String? address;
  final String? phone;
  final bool hasHostel;

  const InstitutionInfo({
    this.id,
    required this.name,
    this.code,
    this.eiin,
    this.type,
    this.logo,
    this.address,
    this.phone,
    this.hasHostel = false,
  });

  factory InstitutionInfo.fromJson(Map<String, dynamic> json) {
    final rawLogo = (json['logo'] ?? json['logo_url'])?.toString().trim();
    return InstitutionInfo(
      id: _asIntOrNull(json['id']),
      name: (json['name'] ?? 'শিক্ষা প্রতিষ্ঠান').toString(),
      code: json['code']?.toString(),
      eiin: json['eiin']?.toString(),
      type: json['type']?.toString(),
      logo: (rawLogo != null && rawLogo.isNotEmpty) ? rawLogo : null,
      address: json['address']?.toString(),
      phone: json['phone']?.toString(),
      hasHostel: json['has_hostel'] == true || json['has_hostel'] == 1 || json['has_hostel'] == 'true',
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'name': name,
        'code': code,
        'eiin': eiin,
        'type': type,
        'logo': logo,
        'address': address,
        'phone': phone,
        'has_hostel': hasHostel,
      };
}

class TeacherSalaryStructure {
  final String payGrade;
  final double basicSalary;
  final double houseRentAllowance;
  final double medicalAllowance;
  final double transportAllowance;
  final double otherAllowance;
  final double providentFundDeduction;
  final double taxDeduction;
  final String? paymentMethod;
  final String? bankName;
  final String? accountNumber;

  const TeacherSalaryStructure({
    required this.payGrade,
    required this.basicSalary,
    required this.houseRentAllowance,
    required this.medicalAllowance,
    required this.transportAllowance,
    required this.otherAllowance,
    required this.providentFundDeduction,
    required this.taxDeduction,
    this.paymentMethod,
    this.bankName,
    this.accountNumber,
  });

  double get grossSalary =>
      basicSalary + houseRentAllowance + medicalAllowance + transportAllowance + otherAllowance;

  double get totalDeduction => providentFundDeduction + taxDeduction;

  double get netSalary => grossSalary - totalDeduction;

  factory TeacherSalaryStructure.fromJson(Map<String, dynamic> json) {
    return TeacherSalaryStructure(
      payGrade: (json['pay_grade'] ?? 'সাধারণ').toString(),
      basicSalary: _asDouble(json['basic_salary']),
      houseRentAllowance: _asDouble(json['house_rent_allowance']),
      medicalAllowance: _asDouble(json['medical_allowance']),
      transportAllowance: _asDouble(json['transport_allowance']),
      otherAllowance: _asDouble(json['other_allowance']),
      providentFundDeduction: _asDouble(json['provident_fund_deduction']),
      taxDeduction: _asDouble(json['tax_deduction']),
      paymentMethod: json['payment_method']?.toString(),
      bankName: json['bank_name']?.toString(),
      accountNumber: json['account_number']?.toString(),
    );
  }
}

class TeacherPayroll {
  final int id;
  final String payrollMonth;
  final String monthLabel;
  final String payslipNo;
  final double basicSalary;
  final double grossSalary;
  final double totalDeduction;
  final double netSalary;
  final double paidAmount;
  final String paymentStatus;
  final String? paymentMethod;
  final String? transactionRef;
  final String? paidAt;
  final String? remarks;

  const TeacherPayroll({
    required this.id,
    required this.payrollMonth,
    required this.monthLabel,
    required this.payslipNo,
    required this.basicSalary,
    required this.grossSalary,
    required this.totalDeduction,
    required this.netSalary,
    required this.paidAmount,
    required this.paymentStatus,
    this.paymentMethod,
    this.transactionRef,
    this.paidAt,
    this.remarks,
  });

  factory TeacherPayroll.fromJson(Map<String, dynamic> json) {
    return TeacherPayroll(
      id: _asIntOrNull(json['id']) ?? 0,
      payrollMonth: (json['payroll_month'] ?? '').toString(),
      monthLabel: (json['month_label'] ?? json['payroll_month'] ?? '').toString(),
      payslipNo: (json['payslip_no'] ?? '').toString(),
      basicSalary: _asDouble(json['basic_salary']),
      grossSalary: _asDouble(json['gross_salary']),
      totalDeduction: _asDouble(json['total_deduction']),
      netSalary: _asDouble(json['net_salary']),
      paidAmount: _asDouble(json['paid_amount']),
      paymentStatus: (json['payment_status'] ?? 'pending').toString(),
      paymentMethod: json['payment_method']?.toString(),
      transactionRef: json['transaction_ref']?.toString(),
      paidAt: json['paid_at']?.toString(),
      remarks: json['remarks']?.toString(),
    );
  }
}
